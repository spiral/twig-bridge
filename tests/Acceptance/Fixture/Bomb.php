<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests\Acceptance\Fixture;

/**
 * A view variable whose method fails.
 */
final class Bomb
{
    public function explode(): never
    {
        throw new \DomainException('boom');
    }
}
