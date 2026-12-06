<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests\Acceptance\Fixture;

use Spiral\Views\ViewInterface;
use Spiral\Views\ViewsInterface;

/**
 * A `ViewsInterface` an application binds over `ViewManager`, delegating every call to it.
 */
final class ViewsDecorator implements ViewsInterface
{
    public function __construct(
        private readonly ViewsInterface $views,
    ) {}

    public function get(string $path): ViewInterface
    {
        return $this->views->get($path);
    }

    public function compile(string $path): void
    {
        $this->views->compile($path);
    }

    public function reset(string $path): void
    {
        $this->views->reset($path);
    }

    public function render(string $path, array $data = []): string
    {
        return $this->views->render($path, $data);
    }
}
