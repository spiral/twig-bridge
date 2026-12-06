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
 *
 * Add to the environment here, do not read from it: `getFunction()`, `getFilters()`, `getTokenParsers()` and other
 * getters of extension contents initialize the extensions, after which the next configurators and hooks fail on
 * structural changes.
 */
interface EnvironmentConfiguratorInterface
{
    public function configure(Environment $twig): void;
}
