<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests;

use Spiral\Boot\AbstractKernel;
use Spiral\Boot\Bootloader\CoreBootloader;
use Spiral\Tokenizer\Bootloader\TokenizerBootloader;

/**
 * Boots only the bootloaders a test asks for. spiral/testing ships the same kernel, but that package
 * depends on PHPUnit.
 */
final class TestApp extends AbstractKernel
{
    protected const SYSTEM = [
        CoreBootloader::class,
        TokenizerBootloader::class,
    ];

    private array $bootloaders = [];

    public function withBootloaders(array $bootloaders): self
    {
        $this->bootloaders = $bootloaders;

        return $this;
    }

    protected function defineBootloaders(): array
    {
        return $this->bootloaders;
    }

    protected function bootstrap(): void
    {
    }

    protected function mapDirectories(array $directories): array
    {
        return \array_merge(
            [
                'public' => $directories['root'] . '/public/',
                'vendor' => $directories['root'] . '/vendor/',
                'runtime' => $directories['root'] . '/runtime/',
                'cache' => $directories['root'] . '/runtime/cache/',
                'config' => $directories['app'] . '/config/',
                'resources' => $directories['app'] . '/resources/',
            ],
            $directories,
        );
    }
}
