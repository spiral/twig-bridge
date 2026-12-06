<?php

declare(strict_types=1);

namespace Spiral\Twig;

use Spiral\Twig\Exception\SyntaxException;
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

    /**
     * @param TwigCacheInterface|null $cache Takes precedence over the `cache` option; `null` leaves that option in effect.
     * @param array $options Twig environment options.
     * @param array<ExtensionInterface> $extensions
     * @param array<ProcessorInterface> $processors
     */
    public function __construct(
        private readonly ?TwigCacheInterface $cache = null,
        private readonly array $options = [],
        private readonly array $extensions = [],
        private readonly array $processors = [],
    ) {}

    #[\Override]
    public function withLoader(LoaderInterface $loader): self
    {
        $engine = clone $this;
        $engine->loader = $loader->withExtension(self::EXTENSION);
        $engine->environments = [];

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
     * Returns the environment of the context as it is now: one environment per distinct context, whose
     * templates keep resolving in that context however the given one changes later.
     */
    public function getEnvironment(ContextInterface $context): Environment
    {
        if ($this->loader === null) {
            throw new EngineException('No associated environment found.');
        }

        $context = self::freeze($context);

        return $this->environments[$context->getID()] ??= $this->createEnvironment($this->loader, $context);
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
            $frozen = $frozen->withDependency(
                new ValueDependency($dependency->getName(), $dependency->getValue(), $dependency->getVariants()),
            );
        }

        return $frozen;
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

        return $environment;
    }

    private function normalize(string $path): string
    {
        $path = $this->getLoader()->load($path);

        // Twig loads the template again by this name; a dotted name such as `base.html` resolves only with its extension.
        return \sprintf('%s:%s.%s', $path->getNamespace(), $path->getName(), self::EXTENSION);
    }
}
