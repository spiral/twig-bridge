<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests;

use Spiral\Core\Container\Autowire;
use Spiral\Twig\Bootloader\TwigBootloader;
use Spiral\Twig\Config\TwigConfig;
use Spiral\Twig\Exception\ConfigException;
use Spiral\Twig\Tests\Acceptance\Fixture\ShoutConfigurator;
use Spiral\Twig\TwigEngine;
use Spiral\Views\Processor\ContextProcessor;
use Testo\Assert;
use Testo\Expect;
use Testo\Test;
use Twig\Extension\CoreExtension;

#[Test]
final class ConfigTest extends BaseTest
{
    public function testOptions(): void
    {
        $config = new TwigConfig([
            'options' => ['option' => 'value'],
        ]);

        Assert::same($config->getOptions(), ['option' => 'value', 'autoescape' => 'name']);
    }

    public function testAutoescapeDefaultsToName(): void
    {
        Assert::same((new TwigConfig())->getOptions(), ['autoescape' => 'name']);
    }

    public function testExplicitAutoescapeWins(): void
    {
        foreach (['html', false] as $value) {
            $config = new TwigConfig(['options' => ['autoescape' => $value]]);

            Assert::same($config->getOptions(), ['autoescape' => $value]);
        }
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

    public function testObjectsArePassedAsIs(): void
    {
        $processor = new ContextProcessor();
        $extension = new CoreExtension();
        $config = new TwigConfig([
            'processors' => [$processor],
            'extensions' => [$extension],
        ]);

        Assert::same($config->getProcessors(), [$processor]);
        Assert::same($config->getExtensions(), [$extension]);
    }

    public function testInvalidExtensionThrowsConfigException(): never
    {
        Expect::exception(ConfigException::class);

        (new TwigConfig(['extensions' => [123]]))->getExtensions();
    }

    public function testConfiguratorsAreWiredLikeExtensions(): void
    {
        $closure = static function (): void {};
        $config = new TwigConfig(['configurators' => [ShoutConfigurator::class, $closure]]);

        [$wired, $given] = $config->getConfigurators();

        Assert::instanceOf($wired->resolve($this->getContainer()), ShoutConfigurator::class);
        Assert::same($given, $closure);
    }

    public function testInvalidConfiguratorThrowsConfigException(): never
    {
        Expect::exception(ConfigException::class);

        (new TwigConfig(['configurators' => [[]]]))->getConfigurators();
    }

    public function testConfiguratorStringMustNameAConfiguratorClass(): void
    {
        foreach (['strlen', ShoutConfigurator::class . '::configure', 'App\\Missing', CoreExtension::class] as $name) {
            $rejected = false;
            try {
                (new TwigConfig(['configurators' => [$name]]))->getConfigurators();
            } catch (ConfigException) {
                $rejected = true;
            }

            Assert::true($rejected, $name);
        }
    }

    public function testInvalidProcessorThrowsConfigException(): never
    {
        Expect::exception(ConfigException::class);

        (new TwigConfig(['processors' => [null]]))->getProcessors();
    }

    public function testNonArrayEntryThrowsConfigException(): never
    {
        Expect::exception(ConfigException::class);

        (new TwigConfig(['options' => 'debug']))->getOptions();
    }

    public function testEmptyClassNameThrowsConfigException(): never
    {
        Expect::exception(ConfigException::class);

        (new TwigConfig(['extensions' => ['']]))->getExtensions();
    }

    public function testObjectOfWrongTypeThrowsConfigException(): void
    {
        $this->getContainer()->get(TwigBootloader::class)->addProcessor(new CoreExtension());

        try {
            $this->getContainer()->get(TwigEngine::class);
            Assert::fail('The engine was built with an extension in place of a processor.');
        } catch (\Throwable $e) {
            // The container wraps errors raised by a factory into its own exceptions.
            while (!$e instanceof ConfigException && $e->getPrevious() !== null) {
                $e = $e->getPrevious();
            }

            Assert::instanceOf($e, ConfigException::class);
        }
    }

    public function testConfiguratorOfWrongShapeThrowsConfigException(): void
    {
        $invokable = new class {
            public function __invoke(\Twig\Environment $twig): void {}
        };

        foreach ([static fn(string $name) => null, $invokable] as $configurator) {
            $this->setUp();
            $this->getContainer()->get(TwigBootloader::class)->addConfigurator($configurator);

            $e = null;
            try {
                $this->getContainer()->get(TwigEngine::class);
            } catch (\Throwable $e) {
            }

            // The container wraps errors raised by a factory into its own exceptions.
            while ($e !== null && !$e instanceof ConfigException) {
                $e = $e->getPrevious();
            }
            Assert::instanceOf($e, ConfigException::class);
        }
    }

    public function testDebugConfig(): void
    {
        $loader = $this->getContainer()->get(TwigBootloader::class);
        $loader->setOption('debug', true);

        $config = $this->getContainer()->get(TwigConfig::class);

        Assert::equals($config->getOptions()['debug'], true);
    }
}
