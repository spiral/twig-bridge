<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests\Acceptance\Fixture;

use Twig\Environment;
use Twig\Extension\AbstractExtension;

/**
 * Takes the environment in its constructor, which the engine cannot provide while it is being created.
 */
final class EnvironmentAwareExtension extends AbstractExtension
{
    public function __construct(
        public readonly Environment $environment,
    ) {}
}
