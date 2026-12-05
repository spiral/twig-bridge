<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests;

use Testo\Test;
use Testo\Expect;
use Spiral\Twig\TwigEngine;
use Spiral\Twig\TwigLoader;
use Spiral\Views\Exception\EngineException;
use Spiral\Views\ViewContext;
use Spiral\Views\ViewLoader;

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
