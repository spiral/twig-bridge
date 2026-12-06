<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests\Acceptance\Fixture;

use Spiral\Twig\EnvironmentConfiguratorInterface;
use Twig\Environment;
use Twig\TwigFilter;

/**
 * Adds a filter, `shout` by default, that turns the value to upper case and appends the mark.
 */
final class ShoutConfigurator implements EnvironmentConfiguratorInterface
{
    public function __construct(
        private readonly string $name = 'shout',
        private readonly string $mark = '!',
    ) {}

    public function configure(Environment $twig): void
    {
        $twig->addFilter(new TwigFilter($this->name, fn(string $value): string => \strtoupper($value) . $this->mark));
    }
}
