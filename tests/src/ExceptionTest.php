<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests;

use Spiral\Twig\TwigEngine;
use Spiral\Twig\TwigLoader;
use Spiral\Views\Exception\EngineException;
use Spiral\Views\ViewContext;
use Spiral\Views\ViewLoader;
use Testo\Expect;
use Testo\Test;

#[Test]
final class ExceptionTest extends BaseTest
{
    public function testNoLoader(): void
    {
        Expect::exception(EngineException::class);

        $twig = new TwigEngine(null, []);
        $twig->getLoader();
    }

    public function testNoEnvironment(): void
    {
        Expect::exception(EngineException::class);

        $twig = new TwigEngine(null, []);
        $twig->getEnvironment(new ViewContext());
    }

    public function testLoaderNoContext(): void
    {
        Expect::exception(EngineException::class);

        $l = new ViewLoader([]);

        $loader = new TwigLoader($l->withExtension('twig'), []);
        $loader->getSourceContext('test');
    }
}
