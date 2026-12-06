<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests\Acceptance\Fixture;

use Spiral\Twig\EnvironmentConfiguratorInterface;
use Twig\Environment;

/**
 * Takes the environment in its constructor instead of in configure().
 */
final class EnvironmentAwareConfigurator implements EnvironmentConfiguratorInterface
{
    public function __construct(
        public readonly Environment $environment,
    ) {}

    public function configure(Environment $twig): void {}
}
