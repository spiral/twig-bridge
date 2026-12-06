<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests\Acceptance\Fixture;

use Spiral\Twig\TwigEngine;
use Twig\Extension\AbstractExtension;

/**
 * Takes the Twig engine in its constructor, which is being created when the extension is.
 */
final class EngineAwareExtension extends AbstractExtension
{
    public function __construct(
        public readonly TwigEngine $engine,
    ) {}
}
