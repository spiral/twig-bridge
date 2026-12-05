<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests\Acceptance\Fixture;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * `greet` filter and `greeting()` function; the greeting word comes from the constructor.
 */
final class GreetingExtension extends AbstractExtension
{
    public function __construct(
        private readonly string $greeting = 'Hello',
    ) {
    }

    public function getFilters(): array
    {
        return [new TwigFilter('greet', fn (string $name): string => $this->greeting . ', ' . $name)];
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('greeting', fn (): string => $this->greeting)];
    }
}
