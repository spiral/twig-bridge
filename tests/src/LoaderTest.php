<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests;

use Spiral\Twig\TwigLoader;
use Spiral\Views\Context\ValueDependency;
use Spiral\Views\Exception\EngineException;
use Spiral\Views\LoaderInterface;
use Spiral\Views\ViewContext;
use Spiral\Views\ViewLoader;
use Testo\Assert;
use Testo\Expect;
use Testo\Test;

#[Test]
final class LoaderTest
{
    public function testCacheKeyRequiresContext(): void
    {
        Expect::exception(EngineException::class);

        $this->loader()->getCacheKey('test');
    }

    public function testCacheKeyDependsOnContext(): void
    {
        $loader = $this->loader();
        $context = new ViewContext();
        $localized = $context->withDependency(new ValueDependency('locale', 'ru'));

        $loader->setContext($context);
        $default = $loader->getCacheKey('test');
        $loader->setContext($localized);
        $translated = $loader->getCacheKey('test');

        Assert::same($default, $this->filename() . '.' . $context->getID());
        Assert::same($translated, $this->filename() . '.' . $localized->getID());
        Assert::notSame($default, $translated);
    }

    public function testIsFresh(): void
    {
        $mtime = \filemtime($this->filename());
        $loader = $this->loader();

        Assert::true($loader->isFresh('test', $mtime + 1));
        Assert::false($loader->isFresh('test', $mtime));
    }

    public function testExists(): void
    {
        $loader = $this->loader();

        Assert::true($loader->exists('test'));
        Assert::true($loader->exists('default:test'));
        Assert::false($loader->exists('missing'));
    }

    private function loader(): TwigLoader
    {
        return new TwigLoader($this->views(), []);
    }

    private function views(): LoaderInterface
    {
        return (new ViewLoader(['default' => [__DIR__ . '/../app/views/default']]))->withExtension('twig');
    }

    private function filename(): string
    {
        return $this->views()->load('test')->getFilename();
    }
}
