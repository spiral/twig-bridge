<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests\Acceptance\Fixture;

use Spiral\Views\ViewManager;
use Twig\Extension\AbstractExtension;

/**
 * Takes the view manager in its constructor, which holds the engine being created.
 */
final class ViewManagerAwareExtension extends AbstractExtension
{
    public function __construct(
        public readonly ViewManager $views,
    ) {}
}
