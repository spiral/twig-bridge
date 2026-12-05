<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests\Acceptance\Fixture;

use Spiral\Views\DependencyInterface;

/**
 * View cache dependency `theme`: `light` by default, `dark` as the other variant.
 */
final class ThemeDependency implements DependencyInterface
{
    public function getName(): string
    {
        return 'theme';
    }

    public function getValue(): string
    {
        return 'light';
    }

    public function getVariants(): array
    {
        return ['light', 'dark'];
    }
}
