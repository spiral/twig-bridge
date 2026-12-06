<?php

declare(strict_types=1);

namespace Spiral\Twig\Internal;

use Spiral\Twig\TwigEngine;
use Twig\Environment;

/**
 * Hooks of a family of engines derived from one another through `withLoader()`, and the environments those
 * engines have created so far.
 *
 * @internal
 */
final class EnvironmentHooks
{
    /** @var list<\Closure(Environment): void> */
    private array $hooks = [];

    /**
     * Keyed by the engine, not by the environment: an environment holds reference cycles and outlives a dropped
     * engine until the cycle collector runs, while the engine itself is freed at once.
     *
     * @var \WeakMap<TwigEngine, list<Environment>>
     */
    private \WeakMap $environments;

    private bool $running = false;

    public function __construct()
    {
        $this->environments = new \WeakMap();
    }

    /**
     * Whether the closure can be called with an environment as its only argument, passed by value.
     */
    public static function acceptsEnvironment(\Closure $closure): bool
    {
        $function = new \ReflectionFunction($closure);
        if ($function->getNumberOfRequiredParameters() > 1) {
            return false;
        }

        $parameters = $function->getParameters();
        if ($parameters === []) {
            return true;
        }

        // By reference, a closure could replace the environment the engine keeps.
        return !$parameters[0]->isPassedByReference() && self::allows($parameters[0]->getType());
    }

    /**
     * Runs the hook on the known environments and keeps it for the later ones. A hook that throws is not kept;
     * what it changed in the environments it ran on before stays changed.
     *
     * @param \Closure(Environment): void $hook
     * @throws \LogicException When called from a running hook or configurator.
     */
    public function add(\Closure $hook): void
    {
        // A hook added from a hook would run in a different order on existing and new environments, and one that
        // adds a hook on every call would multiply.
        $this->running and throw new \LogicException(
            'TwigEngine::configure() cannot be called from a running Twig hook or configurator.',
        );

        $this->run(function () use ($hook): void {
            foreach ($this->environments as $environments) {
                foreach ($environments as $environment) {
                    $hook($environment);
                }
            }
        });

        $this->hooks[] = $hook;
    }

    /**
     * Runs the configurators, then the hooks, on a new environment of the engine. The environment is known to later
     * hooks only if none of them threw.
     *
     * @param list<\Closure(Environment): void> $configurators
     */
    public function attach(TwigEngine $engine, Environment $environment, array $configurators): void
    {
        $this->run(function () use ($environment, $configurators): void {
            foreach ([...$configurators, ...$this->hooks] as $configurator) {
                $configurator($environment);
            }
        });

        $environments = $this->environments[$engine] ?? [];
        $environments[] = $environment;
        $this->environments[$engine] = $environments;
    }

    private static function allows(?\ReflectionType $type): bool
    {
        if ($type === null) {
            return true;
        }

        if ($type instanceof \ReflectionUnionType) {
            return \array_filter($type->getTypes(), self::allows(...)) !== [];
        }

        if ($type instanceof \ReflectionIntersectionType) {
            return \array_filter($type->getTypes(), self::allows(...)) === $type->getTypes();
        }

        $class = new \ReflectionClass(Environment::class);
        $accepted = ['mixed', 'object', ...$class->getInterfaceNames()];
        for (; $class !== false; $class = $class->getParentClass()) {
            $accepted[] = $class->getName();
        }

        return $type instanceof \ReflectionNamedType
            && \in_array(\strtolower($type->getName()), \array_map(\strtolower(...), $accepted), true);
    }

    /**
     * @param \Closure(): void $callback
     */
    private function run(\Closure $callback): void
    {
        $running = $this->running;
        $this->running = true;
        try {
            $callback();
        } finally {
            $this->running = $running;
        }
    }
}
