<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests\Acceptance\Fixture;

use Twig\Environment;

/**
 * A service that needs the environment, so anything taking it needs the environment indirectly.
 */
final class EnvironmentConsumer
{
    public function __construct(
        public readonly Environment $environment,
    ) {}
}
