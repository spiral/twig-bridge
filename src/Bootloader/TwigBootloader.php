<?php

declare(strict_types=1);

namespace Spiral\Twig\Bootloader;

use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use Spiral\Boot\Bootloader\Bootloader;
use Spiral\Config\ConfiguratorInterface;
use Spiral\Config\Patch\Append;
use Spiral\Core\Container\Autowire;
use Spiral\Core\FactoryInterface;
use Spiral\Translator\TranslatorInterface;
use Spiral\Twig\Config\TwigConfig;
use Spiral\Twig\EnvironmentConfiguratorInterface;
use Spiral\Twig\Exception\ConfigException;
use Spiral\Twig\Extension\ContainerExtension;
use Spiral\Twig\Extension\TranslatorExtension;
use Spiral\Twig\Internal\EngineConstruction;
use Spiral\Twig\Internal\EnvironmentHooks;
use Spiral\Twig\TwigCache;
use Spiral\Twig\TwigEngine;
use Spiral\Views\Bootloader\ViewsBootloader;
use Spiral\Views\Config\ViewsConfig;
use Spiral\Views\Exception\EngineException;
use Spiral\Views\Processor\ContextProcessor;
use Spiral\Views\ProcessorInterface;
use Spiral\Views\ViewManager;
use Spiral\Views\ViewsInterface;
use Twig\Environment;
use Twig\Extension\ExtensionInterface;

final class TwigBootloader extends Bootloader
{
    protected const SINGLETONS = [
        TwigEngine::class => [self::class, 'twigEngine'],
    ];

    /** Not a singleton: each request returns the environment of the view context active at that moment. */
    protected const BINDINGS = [
        Environment::class => [self::class, 'environment'],
    ];

    /**
     * Ships with spiral/framework, not with a component; named by string so static analysis of the components alone
     * resolves it. Bound only when the framework's TranslatedCacheBootloader runs.
     */
    private const LOCALE_PROCESSOR = 'Spiral\Translator\Views\LocaleProcessor';

    /** @var \WeakMap<ContainerInterface, true>|null Containers currently building the `TwigEngine` singleton. */
    private static ?\WeakMap $buildingEngine = null;

    /**
     * @param ConfiguratorInterface<*> $config
     */
    public function __construct(
        private readonly ConfiguratorInterface $config,
    ) {}

    public function init(ContainerInterface $container, ViewsBootloader $views): void
    {
        $this->config->setDefaults(TwigConfig::CONFIG, [
            'options' => [],
            'extensions' => [ContainerExtension::class],
            'processors' => [ContextProcessor::class],
            'configurators' => [],
        ]);

        $views->addEngine(TwigEngine::class);

        if ($container->has(self::LOCALE_PROCESSOR)) {
            $this->addProcessor(self::LOCALE_PROCESSOR);
        }
    }

    public function setOption(string $key, mixed $value): void
    {
        $this->config->modify(TwigConfig::CONFIG, new Append('options', $key, $value));
    }

    public function addExtension(mixed $extension): void
    {
        $this->config->modify(TwigConfig::CONFIG, new Append('extensions', null, $extension));
    }

    public function addProcessor(mixed $processor): void
    {
        $this->config->modify(TwigConfig::CONFIG, new Append('processors', null, $processor));
    }

    /**
     * Adds a configurator the engine runs on every Twig environment, one per view context, before the environment
     * initializes its extensions on the first compile: the place for functions, filters, tests, globals and other
     * changes Twig accepts only until then.
     *
     * Call it in `init()`: once the engine is created, the config is frozen. A closure must take the environment,
     * by value, as its only argument, and a string must name a class implementing the interface; otherwise creating
     * the engine throws a `ConfigException`. Other callables are not accepted.
     *
     * @param \Closure(Environment): void|EnvironmentConfiguratorInterface|Autowire<*>|class-string<EnvironmentConfiguratorInterface> $configurator
     */
    public function addConfigurator(mixed $configurator): void
    {
        $this->config->modify(TwigConfig::CONFIG, new Append('configurators', null, $configurator));
    }

    /**
     * @throws EngineException
     */
    private static function viewManager(ContainerInterface $container): ViewManager
    {
        try {
            /** @var mixed $manager */
            $manager = $container->get(ViewManager::class);
        } catch (ContainerExceptionInterface $e) {
            throw new EngineException(
                \sprintf('%s is not available: %s %s', ViewManager::class, $e->getMessage(), self::hint()),
                previous: $e,
            );
        }

        return $manager instanceof ViewManager ? $manager : throw new EngineException(\sprintf(
            '%s resolves to %s. %s',
            ViewManager::class,
            \get_debug_type($manager),
            self::hint(),
        ));
    }

    private static function hint(): string
    {
        return \sprintf(
            'Bind %s yourself, or bind %s to a %s with the Twig engine.',
            Environment::class,
            ViewsInterface::class,
            ViewManager::class,
        );
    }

    private function twigEngine(
        TwigConfig $config,
        ViewsConfig $viewConfig,
        FactoryInterface $factory,
        ContainerInterface $container,
    ): TwigEngine {
        // Static, keyed by container: the container may call each factory on its own instance of this bootloader.
        $building = self::$buildingEngine ??= new \WeakMap();
        $building[$container] = true;

        try {
            return EngineConstruction::build(
                fn(): TwigEngine => $this->createEngine($config, $viewConfig, $factory, $container),
            );
        } finally {
            unset($building[$container]);
        }
    }

    private function createEngine(
        TwigConfig $config,
        ViewsConfig $viewConfig,
        FactoryInterface $factory,
        ContainerInterface $container,
    ): TwigEngine {
        $extensions = [];
        $hasTranslator = false;
        foreach ($config->getExtensions() as $extension) {
            $extension = $this->resolve($extension, ExtensionInterface::class, $factory);
            $hasTranslator = $hasTranslator || $extension instanceof TranslatorExtension;
            $extensions[] = $extension;
        }

        // Added here, not in `init()`: only the final list shows whether the app registered it itself,
        // and Twig refuses the same extension class twice. Prepended because Twig lets the last
        // registered extension win a name clash, and the app's own `trans`/`locale` must keep working.
        if (!$hasTranslator && $container->has(TranslatorInterface::class)) {
            \array_unshift($extensions, $factory->make(TranslatorExtension::class));
        }

        $processors = [];
        foreach ($config->getProcessors() as $processor) {
            $processors[] = $this->resolve($processor, ProcessorInterface::class, $factory);
        }

        $configurators = [];
        foreach ($config->getConfigurators() as $configurator) {
            if ($configurator instanceof \Closure) {
                EnvironmentHooks::acceptsEnvironment($configurator) or throw new ConfigException(\sprintf(
                    'A Twig configurator closure must take a %s, by value, as its only argument.',
                    Environment::class,
                ));
                /** @var \Closure(Environment): void $configurator */
                $configurators[] = $configurator;
                continue;
            }

            $configurators[] = $this->resolve($configurator, EnvironmentConfiguratorInterface::class, $factory);
        }

        $cache = null;
        if ($viewConfig->isCacheEnabled()) {
            $cache = new TwigCache($viewConfig->getCacheDirectory());
        }

        return EngineConstruction::configured(
            static fn(): TwigEngine => new TwigEngine($cache, $config->getOptions(), $extensions, $processors, $configurators),
        );
    }

    /**
     * The environment `ViewManager` renders through in its current context, not one of a separate engine.
     *
     * @throws EngineException When no `ViewManager` with a Twig engine is available.
     * @throws ConfigException When asked for while the engine is being created.
     */
    private function environment(ContainerInterface $container): Environment
    {
        // Checked before `ViewsInterface` is resolved: resolving it while the `TwigEngine` singleton is being built
        // creates a `ViewManager` around a second, unconfigured engine instead of failing.
        if (isset(self::$buildingEngine[$container])) {
            throw new ConfigException(\sprintf(
                '%1$s cannot be resolved while the Twig engine is being created: a Twig extension, processor or'
                . ' configurator, or a service one of them takes, needs it in its constructor. Take the environment as'
                . ' an argument instead: `needs_environment` on a TwigFunction or TwigFilter, or %2$s::configure().',
                Environment::class,
                EnvironmentConfiguratorInterface::class,
            ));
        }

        /** @var mixed $views */
        $views = $container->get(ViewsInterface::class);

        // A `ViewsInterface` decorator usually wraps the `ViewManager` singleton and renders through it.
        $manager = $views instanceof ViewManager ? $views : self::viewManager($container);

        // `ViewManager` renders a `.twig` view through the first engine that finds it, so the first Twig engine.
        foreach ($manager->getEngines() as $engine) {
            if ($engine instanceof TwigEngine) {
                return $engine->getEnvironment($manager->getContext());
            }
        }

        throw new EngineException(\sprintf('%s has no %s. %s', ViewManager::class, TwigEngine::class, self::hint()));
    }

    /**
     * @template T of object
     * @param class-string<T> $type
     * @return T
     * @throws ConfigException
     */
    private function resolve(object $item, string $type, FactoryInterface $factory): object
    {
        if ($item instanceof Autowire) {
            $item = $item->resolve($factory);
        }

        if (!$item instanceof $type) {
            throw new ConfigException(\sprintf('Expected an instance of %s, got %s.', $type, \get_debug_type($item)));
        }

        return $item;
    }
}
