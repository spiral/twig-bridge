<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests;

use Testo\Test;
use Testo\Lifecycle\BeforeTest;
use Testo\Assert;
use Spiral\Config\ConfiguratorInterface;
use Spiral\Files\Files;
use Spiral\Files\FilesInterface;
use Spiral\Twig\TwigCache;
use Spiral\Views\Config\ViewsConfig;
use Spiral\Views\ViewContext;

#[Test]
final class CacheTest extends BaseTest
{
    protected FilesInterface $files;

    #[BeforeTest]
    public function setUp(): void
    {
        parent::setUp();

        $this->files = new Files();

        /** @var ConfiguratorInterface $configurator */
        $configurator = $this->getContainer()->get(ConfiguratorInterface::class);
        $configurator->modify(ViewsConfig::CONFIG, new EnableCachePatch());
    }

    public function testCache(): void
    {
        $cacheDir = __DIR__ . '/../app/runtime/cache/';
        Assert::count($this->files->getFiles($cacheDir, '*.php'), 0);

        $twig = $this->getTwig();

        // A template no other test renders: Twig skips the cache write for a template class already loaded in this process.
        Assert::same($twig->get('cache', new ViewContext())->render([]), 'cache');
        Assert::count($this->files->getFiles($cacheDir, '*.php'), 1);

        $twig->reset('cache', new ViewContext());
        Assert::count($this->files->getFiles($cacheDir, '*.php'), 0);

        $cache = new TwigCache($cacheDir);
        Assert::notSame($cache->getTimestamp($cacheDir . '.empty'), 0);
        Assert::same($cache->getTimestamp($cacheDir . '.other'), 0);
    }
}
