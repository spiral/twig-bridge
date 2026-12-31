<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests;

use Spiral\Config\ConfiguratorInterface;
use Spiral\Files\Files;
use Spiral\Files\FilesInterface;
use Spiral\Twig\TwigCache;
use Spiral\Views\Config\ViewsConfig;
use Spiral\Views\ViewContext;
use Testo\Assert;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

#[Test]
final class CacheTest extends BaseTest
{
    protected FilesInterface $files;

    /** Own directory per run: mutation testing runs the suite in parallel processes on one checkout. */
    private string $cacheDir;

    public function testCache(): void
    {
        try {
            Assert::count($this->files->getFiles($this->cacheDir, '*.php'), 0);

            $twig = $this->getTwig();

            // A template no other test renders: Twig skips the cache write for a template class already loaded in this process.
            Assert::same($twig->get('cache', new ViewContext())->render([]), 'cache');
            Assert::count($this->files->getFiles($this->cacheDir, '*.php'), 1);

            $twig->reset('cache', new ViewContext());
            Assert::count($this->files->getFiles($this->cacheDir, '*.php'), 0);

            $cache = new TwigCache($this->cacheDir);
            Assert::notSame($cache->getTimestamp($this->cacheDir . '.empty'), 0);
            Assert::same($cache->getTimestamp($this->cacheDir . '.other'), 0);
        } finally {
            $this->files->deleteDirectory($this->cacheDir);
        }
    }

    #[BeforeTest]
    public function setUp(): void
    {
        parent::setUp();

        $this->files = new Files();
        $this->cacheDir = \sys_get_temp_dir() . '/twig-bridge-cache-' . \bin2hex(\random_bytes(8)) . '/';
        $this->files->ensureDirectory($this->cacheDir);
        $this->files->touch($this->cacheDir . '.empty');

        /** @var ConfiguratorInterface $configurator */
        $configurator = $this->getContainer()->get(ConfiguratorInterface::class);
        $configurator->modify(ViewsConfig::CONFIG, new EnableCachePatch($this->cacheDir));
    }
}
