<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests;

use Testo\Test;
use Testo\Assert;
use Spiral\Core\Container\Autowire;
use Spiral\Twig\Bootloader\TwigBootloader;
use Spiral\Twig\Config\TwigConfig;
use Spiral\Views\Processor\ContextProcessor;
use Twig\Extension\CoreExtension;

#[Test]
final class ConfigTest extends BaseTest
{
    public function testOptions(): void
    {
        $config = new TwigConfig([
            'options' => ['option' => 'value'],
        ]);

        Assert::same($config->getOptions(), ['option' => 'value']);
    }

    public function testWireConfigString(): void
    {
        $config = new TwigConfig([
            'processors' => [ContextProcessor::class],
        ]);

        Assert::instanceOf($config->getProcessors()[0]->resolve($this->getContainer()), ContextProcessor::class);
    }

    public function testWireConfigExtensions(): void
    {
        $config = new TwigConfig([
            'extensions' => [CoreExtension::class],
        ]);

        Assert::instanceOf($config->getExtensions()[0]->resolve($this->getContainer()), CoreExtension::class);
    }

    public function testWireConfig(): void
    {
        $config = new TwigConfig([
            'processors' => [
                new Autowire(ContextProcessor::class),
            ],
        ]);

        Assert::instanceOf($config->getProcessors()[0]->resolve($this->getContainer()), ContextProcessor::class);
    }

    public function testDebugConfig(): void
    {
        $loader = $this->getContainer()->get(TwigBootloader::class);
        $loader->setOption('debug', true);

        $config = $this->getContainer()->get(TwigConfig::class);

        Assert::equals($config->getOptions()['debug'], true);
    }
}
