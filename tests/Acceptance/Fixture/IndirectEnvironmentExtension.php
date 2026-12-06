<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests\Acceptance\Fixture;

use Twig\Extension\AbstractExtension;

/**
 * Needs the environment only through a service it takes, which the constructor check cannot see.
 */
final class IndirectEnvironmentExtension extends AbstractExtension
{
    public function __construct(
        public readonly EnvironmentConsumer $consumer,
    ) {}
}
