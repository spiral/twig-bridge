<?php

declare(strict_types=1);

namespace Spiral\Twig;

use Spiral\Files\Files;
use Spiral\Files\FilesInterface;
use Twig\Cache\CacheInterface as TwigCacheInterface;

final class TwigCache implements TwigCacheInterface
{
    public function __construct(
        private readonly string $directory,
        private readonly FilesInterface $files = new Files(),
    ) {}

    #[\Override]
    public function generateKey(string $name, string $className): string
    {
        $prefix = \sprintf('%s:%s', $name, $className);
        $prefix = \preg_replace('/([^A-Za-z0-9]|-)+/', '-', $prefix) ?? throw new \RuntimeException(\preg_last_error_msg());

        return \sprintf('%s/%s.php', \rtrim($this->directory, '/') . '/', $prefix);
    }

    /**
     * Delete cached files.
     */
    public function delete(string $name, string $className): void
    {
        try {
            $this->files->delete($this->generateKey($name, $className));
        } catch (\Throwable) {
        }
    }

    #[\Override]
    public function write(string $key, string $content): void
    {
        $this->files->write($key, $content, FilesInterface::RUNTIME, true);
    }

    #[\Override]
    public function load(string $key): void
    {
        if ($this->files->exists($key)) {
            /** @psalm-suppress UnresolvableInclude The key is a cache file path built at runtime by generateKey(). */
            include_once $key;
        }
    }

    #[\Override]
    public function getTimestamp(string $key): int
    {
        if ($key !== '' && $this->files->exists($key)) {
            return $this->files->time($key);
        }

        return 0;
    }
}
