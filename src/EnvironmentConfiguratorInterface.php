<?php

declare(strict_types=1);

namespace Spiral\Twig;

use Twig\Environment;

/**
 * Sets up a Twig environment; the engine keeps one per view context.
 *
 * Registered as a configurator, it runs on every new environment after the extensions are added and before the
 * environment initializes them, so it may add functions, filters, tests and globals. Passed to
 * `TwigEngine::configure()`, it also runs on environments already initialized, where Twig accepts only runtime changes.
 */
interface EnvironmentConfiguratorInterface
{
    public function configure(Environment $twig): void;
}
