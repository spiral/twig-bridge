<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests;

use Spiral\Twig\TwigEngine;
use Spiral\Views\ViewContext;
use Spiral\Views\ViewLoader;
use Testo\Assert;
use Testo\Test;
use Twig\Cache\FilesystemCache;

#[Test]
final class EngineCacheTest
{
    public function resetWithoutCacheDoesNothing(): void
    {
        $engine = (new TwigEngine())->withLoader($this->loader());

        $engine->reset('test', new ViewContext());

        Assert::false($engine->getEnvironment(new ViewContext())->getCache());
    }

    public function usesGivenTwigCache(): void
    {
        $cache = new FilesystemCache(__DIR__ . '/../runtime/twig-cache');
        $engine = (new TwigEngine($cache))->withLoader($this->loader());

        $engine->reset('test', new ViewContext());

        Assert::same($engine->getEnvironment(new ViewContext())->getCache(), $cache);
    }

    public function usesCacheOptionWithoutGivenCache(): void
    {
        $directory = __DIR__ . '/../runtime/twig-cache';
        $cache = new FilesystemCache($directory);

        foreach ([$directory, $cache, false] as $option) {
            $engine = (new TwigEngine(options: ['cache' => $option]))->withLoader($this->loader());

            Assert::same($engine->getEnvironment(new ViewContext())->getCache(), $option);
        }
    }

    public function givenCacheTakesPrecedenceOverCacheOption(): void
    {
        $cache = new FilesystemCache(__DIR__ . '/../runtime/twig-cache');
        $engine = (new TwigEngine($cache, ['cache' => __DIR__ . '/../runtime/other']))->withLoader($this->loader());

        Assert::same($engine->getEnvironment(new ViewContext())->getCache(), $cache);
    }

    private function loader(): ViewLoader
    {
        return new ViewLoader(['default' => [__DIR__ . '/../app/views/default']]);
    }
}
