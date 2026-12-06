<?php

declare(strict_types=1);

namespace Spiral\Twig\Internal;

/**
 * A value of its own for each fiber and for the main thread of execution.
 *
 * Calls nest within one fiber, while fibers interleave, so state saved before a call and restored after it is
 * correct only per fiber.
 *
 * @template T
 * @internal
 */
final class FiberLocal
{
    /** @var \WeakMap<\Fiber, T> */
    private \WeakMap $fibers;

    /** @var T */
    private mixed $main;

    /**
     * @param T $default
     */
    public function __construct(
        private readonly mixed $default,
    ) {
        $this->fibers = new \WeakMap();
        $this->main = $default;
    }

    /**
     * @return T
     */
    public function get(): mixed
    {
        $fiber = \Fiber::getCurrent();
        if ($fiber === null) {
            return $this->main;
        }

        return $this->fibers[$fiber] ?? $this->default;
    }

    /**
     * @param T $value
     */
    public function set(mixed $value): void
    {
        $fiber = \Fiber::getCurrent();
        if ($fiber === null) {
            $this->main = $value;
        } elseif ($value === $this->default) {
            unset($this->fibers[$fiber]);
        } else {
            $this->fibers[$fiber] = $value;
        }
    }
}
