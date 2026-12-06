<?php

declare(strict_types=1);

namespace Spiral\Twig\Internal;

use Spiral\Twig\EnvironmentConfiguratorInterface;
use Spiral\Twig\Exception\ConfigException;
use Spiral\Twig\TwigEngine;
use Spiral\Views\ViewManager;
use Spiral\Views\ViewsInterface;
use Twig\Environment;

/**
 * Keeps an unconfigured `TwigEngine` from being made while `TwigBootloader` builds the configured one.
 *
 * While the singleton factory runs, the container disables its binding, so a `ViewManager` created meanwhile — by a
 * class that needs the views — gets a `TwigEngine` autowired with default arguments and renders through it for good.
 * Process-wide: an engine constructed by hand during a build is refused too, including by another fiber while a
 * class's constructor suspends the build.
 *
 * @internal
 */
final class EngineConstruction
{
    private static int $building = 0;

    /**
     * @template T
     * @param \Closure(): T $build
     * @return T
     */
    public static function build(\Closure $build): mixed
    {
        ++self::$building;
        try {
            return $build();
        } finally {
            --self::$building;
        }
    }

    /**
     * Lets the build construct the configured engine itself.
     *
     * @template T
     * @param \Closure(): T $construct
     * @return T
     */
    public static function configured(\Closure $construct): mixed
    {
        $building = self::$building;
        self::$building = 0;
        try {
            return $construct();
        } finally {
            self::$building = $building;
        }
    }

    /**
     * @throws ConfigException
     */
    public static function assertAllowed(): void
    {
        self::$building === 0 or throw new ConfigException(\sprintf(
            'A Twig engine is being created while the configured one is being built, so the views would render without'
            . ' its extensions, options, configurators and hooks: a Twig extension, processor or configurator, or a'
            . ' service one of them takes, needs %1$s, %2$s, %3$s or %4$s in its constructor. Resolve the views where'
            . ' they are used, and take the environment as an argument: `needs_environment` on a TwigFunction or'
            . ' TwigFilter, or %5$s::configure().',
            ViewsInterface::class,
            ViewManager::class,
            Environment::class,
            TwigEngine::class,
            EnvironmentConfiguratorInterface::class,
        ));
    }
}
