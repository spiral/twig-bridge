<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests\Acceptance\Fixture;

/**
 * A container service for templates to call through `get()`.
 */
final class Clock
{
    public function __construct(
        public readonly string $now = '12:00',
    ) {
    }
}
