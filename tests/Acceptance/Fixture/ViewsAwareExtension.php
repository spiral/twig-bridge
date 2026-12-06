<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests\Acceptance\Fixture;

use Spiral\Views\ViewsInterface;
use Twig\Extension\AbstractExtension;

/**
 * Takes the views in its constructor, which hold the engine being created.
 */
final class ViewsAwareExtension extends AbstractExtension
{
    public function __construct(
        public readonly ViewsInterface $views,
    ) {}
}
