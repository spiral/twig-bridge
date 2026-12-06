<?php

declare(strict_types=1);

namespace Spiral\Twig\Bootloader;

use Psr\Container\ContainerInterface;
use Spiral\Boot\Bootloader\Bootloader;
use Spiral\Config\ConfiguratorInterface;
use Spiral\Config\Patch\Append;
use Spiral\Core\Container\Autowire;
use Spiral\Core\FactoryInterface;
use Spiral\Translator\TranslatorInterface;
use Spiral\Translator\Views\LocaleProcessor;
use Spiral\Twig\Config\TwigConfig;
use Spiral\Twig\Exception\ConfigException;
use Spiral\Twig\Extension\ContainerExtension;
use Spiral\Twig\Extension\TranslatorExtension;
use Spiral\Twig\TwigCache;
use Spiral\Twig\TwigEngine;
use Spiral\Views\Bootloader\ViewsBootloader;
use Spiral\Views\Config\ViewsConfig;
use Spiral\Views\Processor\ContextProcessor;
use Spiral\Views\ProcessorInterface;
use Twig\Extension\ExtensionInterface;

final class TwigBootloader extends Bootloader
{
    protected const SINGLETONS = [
        TwigEngine::class => [self::class, 'twigEngine'],
    ];

    public function __construct(
        private readonly ConfiguratorInterface $config,
    ) {}

    public function init(ContainerInterface $container, ViewsBootloader $views): void
    {
        $this->config->setDefaults(TwigConfig::CONFIG, [
            'options' => [],
            'extensions' => [ContainerExtension::class],
            'processors' => [ContextProcessor::class],
        ]);

        $views->addEngine(TwigEngine::class);

        if ($container->has(LocaleProcessor::class)) {
            $this->addProcessor(LocaleProcessor::class);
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

    private function twigEngine(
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

        $cache = null;
        if ($viewConfig->isCacheEnabled()) {
            $cache = new TwigCache($viewConfig->getCacheDirectory());
        }

        return new TwigEngine($cache, $config->getOptions(), $extensions, $processors);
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
