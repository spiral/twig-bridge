<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests;

use Testo\Lifecycle\BeforeTest;
use Testo\Lifecycle\AfterTest;
use Spiral\Boot\Environment;
use Spiral\Core\Container;
use Spiral\Core\ContainerScope;
use Spiral\Views\ViewsInterface;

abstract class BaseTest
{
    private ?Container $container = null;

    public function rootDirectory(): string
    {
        return __DIR__ . '/../';
    }

    public function defineBootloaders(): array
    {
        return [
            \Spiral\Boot\Bootloader\ConfigurationBootloader::class,
            \Spiral\Twig\Bootloader\TwigBootloader::class,
        ];
    }

    #[BeforeTest]
    protected function setUp(): void
    {
        $root = $this->rootDirectory();
        $this->container = new Container();

        TestApp::create(
            directories: [
                'root' => $root,
                'app' => $root . '/app',
                'runtime' => $root . '/runtime',
                'cache' => $root . '/runtime/cache',
            ],
            handleErrors: false,
            container: $this->container,
        )->withBootloaders($this->defineBootloaders())->run(new Environment());

        (new \ReflectionClass(ContainerScope::class))->setStaticPropertyValue('container', $this->container);
    }

    #[AfterTest]
    protected function tearDown(): void
    {
        (new \ReflectionClass(ContainerScope::class))->setStaticPropertyValue('container', null);
        $this->container = null;
    }

    protected function getContainer(): Container
    {
        return $this->container;
    }

    protected function getTwig(): \Spiral\Twig\TwigEngine
    {
        return $this->getContainer()->get(ViewsInterface::class)->getEngines()[0];
    }
}
