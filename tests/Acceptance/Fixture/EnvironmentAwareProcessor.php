<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests\Acceptance\Fixture;

use Spiral\Views\ContextInterface;
use Spiral\Views\ProcessorInterface;
use Spiral\Views\ViewSource;
use Twig\Environment;

/**
 * Takes the environment in its constructor; leaves the source as it is.
 */
final class EnvironmentAwareProcessor implements ProcessorInterface
{
    public function __construct(
        public readonly Environment $environment,
    ) {}

    public function process(ViewSource $source, ContextInterface $context): ViewSource
    {
        return $source;
    }
}
