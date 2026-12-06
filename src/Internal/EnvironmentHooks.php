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
    /** Passes over new environments one `configure()` may take; each takes those the previous one created. */
    private const MAX_PASSES = 100;

    /** @var list<\Closure(Environment): void> */
    private array $hooks = [];

    /**
     * Keyed by the engine, not by the environment: an environment holds reference cycles and outlives a dropped
     * engine until the cycle collector runs, while the engine itself is freed at once.
     *
     * @var \WeakMap<TwigEngine, list<Environment>>
     */
    private \WeakMap $environments;

    /** @var FiberLocal<bool> */
    private readonly FiberLocal $running;

    public function __construct()
    {
        $this->environments = new \WeakMap();
        $this->running = new FiberLocal(false);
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
     * Runs the hook once on each environment known before it returns, those it creates itself included, and keeps
     * it for the later ones. A hook that throws is not kept, but what it changed in other environments stays.
     *
     * @param \Closure(Environment): void $hook
     * @throws \LogicException When called from a running hook or configurator, or when the hook keeps creating
     *         environments of new view contexts.
     */
    public function add(\Closure $hook): void
    {
        // A hook added from a hook would run in a different order on existing and new environments, and one that
        // adds a hook on every call would multiply.
        $this->running->get() and throw new \LogicException(
            'TwigEngine::configure() cannot be called from a running Twig hook or configurator.',
        );

        // The hook is not in the list yet, so an environment it creates while running gets it only on a later pass.
        $this->run(function () use ($hook): void {
            /** @var \WeakMap<Environment, true> $done */
            $done = new \WeakMap();
            for ($pass = 1; ($pending = $this->pending($done)) !== []; ++$pass) {
                $pass > self::MAX_PASSES and throw new \LogicException(\sprintf(
                    'A Twig hook created environments on %d passes in a row; a hook must not create an environment of a new view context on every run.',
                    self::MAX_PASSES,
                ));

                foreach ($pending as [$engine, $environment]) {
                    $done[$environment] = true;
                    // An engine dropped by an earlier run of this pass takes its environments out of use.
                    $engine->get() === null or $hook($environment);
                }
            }
        });

        $this->hooks[] = $hook;
    }

    /**
     * Makes an environment set up by {@see setUp()} known to later hooks.
     */
    public function remember(TwigEngine $engine, Environment $environment): Environment
    {
        $environments = $this->environments[$engine] ?? [];
        $environments[] = $environment;
        $this->environments[$engine] = $environments;

        return $environment;
    }

    /**
     * Runs the configurators, then the hooks, on a new environment. Hooks added meanwhile from another fiber run too.
     *
     * @param list<\Closure(Environment): void> $configurators
     */
    public function setUp(Environment $environment, array $configurators): void
    {
        $this->run(function () use ($environment, $configurators): void {
            foreach ($configurators as $configurator) {
                $configurator($environment);
            }

            for ($i = 0; $i < \count($this->hooks); ++$i) {
                ($this->hooks[$i])($environment);
            }
        });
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
     * @param \WeakMap<Environment, true> $done
     * @return list<array{\WeakReference<TwigEngine>, Environment}>
     */
    private function pending(\WeakMap $done): array
    {
        $pending = [];
        foreach ($this->environments as $engine => $environments) {
            foreach ($environments as $environment) {
                isset($done[$environment]) or $pending[] = [\WeakReference::create($engine), $environment];
            }
        }

        return $pending;
    }

    /**
     * @param \Closure(): void $callback
     */
    private function run(\Closure $callback): void
    {
        $running = $this->running->get();
        $this->running->set(true);
        try {
            $callback();
        } finally {
            $this->running->set($running);
        }
    }
}
