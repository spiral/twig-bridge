<?php

declare(strict_types=1);

namespace Spiral\Twig;

use Spiral\Twig\Exception\ConfigException;
use Spiral\Twig\Exception\SyntaxException;
use Spiral\Twig\Internal\EngineConstruction;
use Spiral\Twig\Internal\EnvironmentHooks;
use Spiral\Twig\Internal\FiberLocal;
use Spiral\Views\Context\ValueDependency;
use Spiral\Views\ContextInterface;
use Spiral\Views\EngineInterface;
use Spiral\Views\Exception\EngineException;
use Spiral\Views\LoaderInterface;
use Spiral\Views\ProcessorInterface;
use Spiral\Views\ViewContext;
use Twig\Cache\CacheInterface as TwigCacheInterface;
use Twig\Environment;
use Twig\Error\SyntaxError;
use Twig\Extension\ExtensionInterface;
use Twig\TemplateWrapper;

final class TwigEngine implements EngineInterface
{
    private const EXTENSION = 'twig';

    private ?LoaderInterface $loader = null;

    /** @var array<string, Environment> Keyed by the context ID. */
    private array $environments = [];

    /** @var FiberLocal<array<string, true>> IDs of the contexts whose environments are being created. */
    private FiberLocal $creating;

    /** @var list<\Closure(Environment): void> */
    private readonly array $configurators;

    /** Shared with the engines cloned by `withLoader()`. */
    private readonly EnvironmentHooks $hooks;

    /**
     * @param TwigCacheInterface|null $cache Takes precedence over the `cache` option; `null` leaves that option in effect.
     * @param array $options Twig environment options.
     * @param array<ExtensionInterface> $extensions
     * @param array<ProcessorInterface> $processors
     * @param array<EnvironmentConfiguratorInterface|\Closure(Environment): void> $configurators Run on every new
     *        environment after the extensions are added, so they may still add functions, filters and globals.
     * @throws \InvalidArgumentException When a closure cannot take an environment as its only argument.
     * @throws ConfigException When called while `TwigBootloader` builds the configured engine, e.g. by the container
     *         autowiring an engine for a class that needs the views.
     */
    public function __construct(
        private readonly ?TwigCacheInterface $cache = null,
        private readonly array $options = [],
        private readonly array $extensions = [],
        private readonly array $processors = [],
        array $configurators = [],
    ) {
        EngineConstruction::assertAllowed();

        $list = [];
        foreach ($configurators as $configurator) {
            $list[] = self::toClosure($configurator);
        }
        $this->configurators = $list;
        $this->hooks = new EnvironmentHooks();
        $this->creating = new FiberLocal([]);
    }

    #[\Override]
    public function withLoader(LoaderInterface $loader): self
    {
        $engine = clone $this;
        $engine->loader = $loader->withExtension(self::EXTENSION);
        $engine->environments = [];
        $engine->creating = new FiberLocal([]);

        return $engine;
    }

    #[\Override]
    public function getLoader(): LoaderInterface
    {
        if ($this->loader === null) {
            throw new EngineException('No associated loader found');
        }

        return $this->loader;
    }

    /**
     * Runs the hook on every environment created so far and on each one created later, by this engine and by
     * the engines it was cloned from or into through `withLoader()`, such as the one inside `ViewManager`.
     *
     * Call it once while the application boots: hooks are kept for the engine's lifetime and the environments
     * are shared by all requests, so per-request data belongs in the render data or `GlobalVariablesInterface`.
     *
     * Once an environment has initialized its extensions, which happens on its first compile or render, it
     * accepts only runtime changes: runtime loaders, values of globals it already has, `CoreExtension` settings.
     * Twig throws a `LogicException` on a new extension, function, filter, test or global there; add those with a
     * configurator. A hook that throws is not kept, but what it changed in other environments before stays.
     *
     * A hook that creates environments runs on them too. Creating an environment of a new context on every run
     * never ends: through an engine of this family, after a hundred passes `configure()` throws a `LogicException`;
     * through a fresh `withLoader()` clone on every run, each new environment's setup recurses until the stack runs out.
     * Running hooks are tracked per fiber: from a fiber started inside a hook or configurator, neither a nested
     * `configure()` nor a request for the environment being set up is caught.
     *
     * @param EnvironmentConfiguratorInterface|\Closure(Environment): void $hook
     * @throws \InvalidArgumentException When the closure cannot take an environment, by value, as its only argument.
     * @throws \LogicException When called from a running hook or configurator, or when the hook keeps creating
     *         environments of new view contexts.
     */
    public function configure(EnvironmentConfiguratorInterface|\Closure $hook): void
    {
        $this->hooks->add(self::toClosure($hook));
    }

    /**
     * Returns the environment of the context as it is now: one environment per distinct context, whose
     * templates keep resolving in that context however the given one changes later.
     *
     * A change made to the returned environment applies to this context only; to set up every environment use
     * a configurator (`TwigBootloader::addConfigurator()`) or {@see configure()}.
     *
     * The context is reduced to its dependencies: the `getID()` and `resolveValue()` of a custom
     * `ContextInterface` are not consulted. Each distinct set of dependency values gets an environment of its
     * own, about 100 KB, kept for the engine's lifetime, so dependency values must come from a small fixed set.
     *
     * @throws \LogicException When a configurator or hook setting up this engine's environment of the same context
     *         asks for it, directly or through a compile or render, in the same fiber. An engine cloned through
     *         `withLoader()` has environments of its own and is not tracked.
     */
    public function getEnvironment(ContextInterface $context): Environment
    {
        if ($this->loader === null) {
            throw new EngineException('No associated environment found.');
        }

        $context = self::freeze($context);
        $id = $context->getID();
        if (isset($this->environments[$id])) {
            return $this->environments[$id];
        }

        $creating = $this->creating->get();
        isset($creating[$id]) and throw new \LogicException(
            'A Twig configurator or hook cannot use the environment of the view context it is setting up.',
        );

        $this->creating->set($creating + [$id => true]);
        try {
            $environment = $this->createEnvironment($this->loader, $context);
        } finally {
            $this->creating->set($creating);
        }

        // Another fiber may have set up an environment of this context meanwhile: the first one finished is kept.
        return $this->environments[$id] ??= $this->hooks->remember($this, $environment);
    }

    #[\Override]
    public function compile(string $path, ContextInterface $context): TemplateWrapper
    {
        try {
            return $this->getEnvironment($context)->load($this->normalize($path));
        } catch (SyntaxError $exception) {
            //Let's clarify exception location
            throw SyntaxException::fromTwig($exception);
        }
    }

    #[\Override]
    public function reset(string $path, ContextInterface $context): void
    {
        $path = $this->normalize($path);

        if ($this->cache instanceof TwigCache) {
            // Not `Environment::removeCache()`: it keeps Twig from writing the template to the cache again in this
            // process, and `ViewManager::compile()` warms the cache up by a reset followed by a compile.
            /** @psalm-suppress InternalMethod */
            $this->cache->delete($path, $this->getEnvironment($context)->getTemplateClass($path));
        }
    }

    #[\Override]
    public function get(string $path, ContextInterface $context): TwigView
    {
        return new TwigView($this->compile($path, $context));
    }

    /**
     * Twig loads included templates while rendering, through the environment's loader, so its context must not
     * change after compilation; a dependency such as the locale reads its value live on every call.
     */
    private static function freeze(ContextInterface $context): ContextInterface
    {
        $frozen = new ViewContext();
        foreach ($context->getDependencies() as $dependency) {
            /** @var mixed $value */
            $value = $dependency->getValue();
            // A Stringable may turn into another string later, while the context ID has already taken this one.
            $frozen = $frozen->withDependency(
                new ValueDependency($dependency->getName(), $value instanceof \Stringable ? (string) $value : $value),
            );
        }

        return $frozen;
    }

    /**
     * @param EnvironmentConfiguratorInterface|\Closure(Environment): void $configurator
     * @return \Closure(Environment): void
     * @throws \InvalidArgumentException
     */
    private static function toClosure(EnvironmentConfiguratorInterface|\Closure $configurator): \Closure
    {
        if ($configurator instanceof EnvironmentConfiguratorInterface) {
            return $configurator->configure(...);
        }

        return EnvironmentHooks::acceptsEnvironment($configurator)
            ? $configurator
            : throw new \InvalidArgumentException(\sprintf(
                'A Twig configurator closure must take a %s, by value, as its only argument.',
                Environment::class,
            ));
    }

    private function createEnvironment(LoaderInterface $loader, ContextInterface $context): Environment
    {
        $twigLoader = new TwigLoader($loader, $this->processors);
        $twigLoader->setContext($context);
        $environment = new Environment($twigLoader, $this->options);

        if ($this->cache !== null) {
            $environment->setCache($this->cache);
        }

        foreach ($this->extensions as $extension) {
            $environment->addExtension($extension);
        }

        $this->hooks->setUp($environment, $this->configurators);

        return $environment;
    }

    private function normalize(string $path): string
    {
        $path = $this->getLoader()->load($path);

        // Twig loads the template again by this name; a dotted name such as `base.html` resolves only with its extension.
        return \sprintf('%s:%s.%s', $path->getNamespace(), $path->getName(), self::EXTENSION);
    }
}
