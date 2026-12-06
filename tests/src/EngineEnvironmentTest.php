<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests;

use Spiral\Twig\EnvironmentConfiguratorInterface;
use Spiral\Twig\TwigEngine;
use Spiral\Views\Context\ValueDependency;
use Spiral\Views\ContextInterface;
use Spiral\Views\DependencyInterface;
use Spiral\Views\Processor\ContextProcessor;
use Spiral\Views\ViewContext;
use Spiral\Views\ViewLoader;
use Testo\Assert;
use Testo\Expect;
use Testo\Fiber\Coroutine;
use Testo\Fiber\RunInFiber;
use Testo\Test;
use Twig\Cache\FilesystemCache;
use Twig\Environment;
use Twig\Extension\CoreExtension;
use Twig\TwigFunction;

/**
 * Every context gets an environment of its own, set up the same way as the others.
 */
#[Test]
final class EngineEnvironmentTest
{
    public function everyEnvironmentGetsExtensionsOptionsAndCache(): void
    {
        $cache = new FilesystemCache(__DIR__ . '/../runtime/twig-cache');
        $engine = (new TwigEngine($cache, ['strict_variables' => true], [new PrefixExtension()]))
            ->withLoader($this->loader());

        foreach (self::themes('light', 'dark', 'blue') as $context) {
            $twig = $engine->getEnvironment($context);

            Assert::true($twig->hasExtension(PrefixExtension::class));
            Assert::true($twig->isStrictVariables());
            Assert::same($twig->getCache(), $cache);
        }
    }

    public function configuratorsRunOnEveryEnvironment(): void
    {
        $configurator = new class implements EnvironmentConfiguratorInterface {
            public function configure(Environment $twig): void
            {
                $twig->addGlobal('brand', 'Spiral');
            }
        };
        $engine = (new TwigEngine(configurators: [
            $configurator,
            static fn(Environment $twig) => $twig->getExtension(CoreExtension::class)->setTimezone('Europe/Paris'),
        ]))->withLoader($this->loader());

        foreach (self::themes('light', 'dark') as $context) {
            $twig = $engine->getEnvironment($context);

            Assert::same($twig->getGlobals()['brand'], 'Spiral');
            Assert::same($twig->getExtension(CoreExtension::class)->getTimezone()->getName(), 'Europe/Paris');
        }
    }

    public function hookReachesExistingAndFutureEnvironments(): void
    {
        $engine = (new TwigEngine())->withLoader($this->loader());
        [$light, $dark] = self::themes('light', 'dark');
        $existing = $engine->getEnvironment($light);

        $engine->configure(static fn(Environment $twig) => $twig->getExtension(CoreExtension::class)->setTimezone('Asia/Tokyo'));

        Assert::same(self::timezone($existing), 'Asia/Tokyo');
        Assert::same(self::timezone($engine->getEnvironment($dark)), 'Asia/Tokyo');
    }

    public function hookReachesEnginesClonedBeforeAndAfter(): void
    {
        $engine = new TwigEngine();
        $before = $engine->withLoader($this->loader());
        $existing = $before->getEnvironment(new ViewContext());

        $engine->configure(static fn(Environment $twig) => $twig->getExtension(CoreExtension::class)->setTimezone('Asia/Tokyo'));
        $after = $engine->withLoader($this->loader());

        Assert::same(self::timezone($existing), 'Asia/Tokyo');
        Assert::same(self::timezone($before->getEnvironment(self::themes('dark')[0])), 'Asia/Tokyo');
        Assert::same(self::timezone($after->getEnvironment(new ViewContext())), 'Asia/Tokyo');
    }

    public function hooksRunAfterConfigurators(): void
    {
        $engine = (new TwigEngine(configurators: [
            static fn(Environment $twig) => $twig->addGlobal('user', 'guest'),
        ]))->withLoader($this->loader());

        $engine->configure(static fn(Environment $twig) => $twig->addGlobal('user', 'Anton'));

        Assert::same($engine->getEnvironment(new ViewContext())->getGlobals()['user'], 'Anton');
    }

    public function hookThatThrowsIsNotKept(): void
    {
        $engine = (new TwigEngine())->withLoader($this->loader());
        $engine->compile('test', self::themes('light')[0]);

        $thrown = self::throws(
            static fn() => $engine->configure(
                static fn(Environment $twig) => $twig->addFunction(new TwigFunction('brand', static fn(): string => 'Spiral')),
            ),
            \LogicException::class,
            'Unable to add function "brand"',
        );

        Assert::true($thrown);
        Assert::null($engine->getEnvironment(self::themes('dark')[0])->getFunction('brand'));
    }

    public function configureFromAHookIsRejected(): never
    {
        $engine = (new TwigEngine())->withLoader($this->loader());
        $engine->configure(static function () use ($engine): void {
            $engine->configure(static function (): void {});
        });

        Expect::exception(\LogicException::class)->withMessageContaining('configure()');

        $engine->getEnvironment(new ViewContext());
    }

    public function configureFromAConfiguratorIsRejected(): never
    {
        $engine = null;
        $engine = (new TwigEngine(configurators: [
            static function () use (&$engine): void {
                $engine?->configure(static function (): void {});
            },
        ]))->withLoader($this->loader());

        Expect::exception(\LogicException::class)->withMessageContaining('configure()');

        $engine->getEnvironment(new ViewContext());
    }

    public function configureWorksAfterAHookThrows(): void
    {
        $engine = (new TwigEngine())->withLoader($this->loader());
        $engine->getEnvironment(new ViewContext());
        $thrown = self::throws(
            static fn() => $engine->configure(static fn() => throw new \RuntimeException('The hook fails.')),
            \RuntimeException::class,
            'The hook fails.',
        );

        Assert::true($thrown);
        Assert::same(self::countHookRuns($engine), 1);
    }

    public function configureWorksAfterANestedConfigureIsRejected(): void
    {
        $engine = (new TwigEngine())->withLoader($this->loader());
        $engine->getEnvironment(new ViewContext());
        $thrown = self::throws(
            static fn() => $engine->configure(static function () use ($engine): void {
                $engine->configure(static function (): void {});
            }),
            \LogicException::class,
            'cannot be called from a running Twig hook',
        );

        Assert::true($thrown);
        Assert::same(self::countHookRuns($engine), 1);
    }

    public function hookRunsOnceOnEnvironmentsCreatedWhileItRuns(): void
    {
        $engine = (new TwigEngine())->withLoader($this->loader());
        [$light, $dark, $blue] = self::themes('light', 'dark', 'blue');
        $engine->getEnvironment($light);
        $next = [$dark, $blue];
        $runs = [];

        $engine->configure(static function (Environment $twig) use ($engine, &$next, &$runs): void {
            $runs[\spl_object_id($twig)] = ($runs[\spl_object_id($twig)] ?? 0) + 1;
            $context = \array_shift($next);
            $context === null or $engine->getEnvironment($context);
        });

        Assert::same(\array_values($runs), [1, 1, 1]);
        Assert::same(\array_keys($runs), \array_map(
            static fn(ContextInterface $context): int => \spl_object_id($engine->getEnvironment($context)),
            [$light, $dark, $blue],
        ));
    }

    public function configuratorAskingForItsOwnEnvironmentIsRejected(): never
    {
        $engine = null;
        $engine = (new TwigEngine(configurators: [
            static function () use (&$engine): void {
                $engine?->getEnvironment(self::themes('dark')[0]);
            },
        ]))->withLoader($this->loader());

        Expect::exception(\LogicException::class)->withMessageContaining('view context it is setting up');

        $engine->getEnvironment(self::themes('dark')[0]);
    }

    public function hookCompilingInItsOwnContextIsRejected(): never
    {
        $engine = (new TwigEngine())->withLoader($this->loader());
        $engine->configure(static function () use ($engine): void {
            $engine->compile('test', new ViewContext());
        });

        Expect::exception(\LogicException::class)->withMessageContaining('view context it is setting up');

        $engine->getEnvironment(new ViewContext());
    }

    public function environmentCanBeCreatedAfterItsConfiguratorAskedForIt(): void
    {
        $calls = 0;
        $engine = null;
        $engine = (new TwigEngine(configurators: [
            static function () use (&$engine, &$calls): void {
                ++$calls === 1 and $engine?->getEnvironment(new ViewContext());
            },
        ]))->withLoader($this->loader());
        $thrown = self::throws(
            static fn() => $engine->getEnvironment(new ViewContext()),
            \LogicException::class,
            'view context it is setting up',
        );

        $environment = $engine->getEnvironment(new ViewContext());

        Assert::true($thrown);
        Assert::same($engine->getEnvironment(new ViewContext()), $environment);
        Assert::same(self::countHookRuns($engine), 1);
    }

    public function hookCreatingNewContextsOnEveryRunIsStoppedAndNotKept(): void
    {
        $engine = (new TwigEngine())->withLoader($this->loader());
        $engine->getEnvironment(new ViewContext());
        $count = 0;
        $hook = static function (Environment $twig) use ($engine, &$count): void {
            $twig->addGlobal('mark', true);
            $engine->getEnvironment(self::themes('theme-' . ++$count)[0]);
        };

        $thrown = self::throws(
            static fn() => $engine->configure($hook),
            \LogicException::class,
            'must not create an environment of a new view context on every run',
        );

        Assert::true($thrown);
        Assert::same($count, 100);
        Assert::false(\array_key_exists('mark', $engine->getEnvironment(self::themes('fresh')[0])->getGlobals()));
    }

    public function hookThrowingOnAnEnvironmentItCreatedIsNotKept(): void
    {
        $engine = (new TwigEngine())->withLoader($this->loader());
        [$light, $dark, $blue] = self::themes('light', 'dark', 'blue');
        $existing = $engine->getEnvironment($light);

        $thrown = self::throws(
            static fn() => $engine->configure(static function (Environment $twig) use ($engine, $existing, $dark): void {
                $twig !== $existing and throw new \RuntimeException('A created environment fails.');
                $twig->addGlobal('mark', true);
                $engine->getEnvironment($dark);
            }),
            \RuntimeException::class,
            'A created environment fails.',
        );

        Assert::true($thrown);
        Assert::false(\array_key_exists('mark', $engine->getEnvironment($blue)->getGlobals()));
    }

    public function hookRunsOnEnvironmentItCreatesInAnotherClone(): void
    {
        $engine = new TwigEngine();
        $first = $engine->withLoader($this->loader());
        $second = $engine->withLoader($this->loader());
        $existing = $first->getEnvironment(new ViewContext());
        $runs = [];

        $engine->configure(static function (Environment $twig) use ($second, &$runs): void {
            $runs[\spl_object_id($twig)] = ($runs[\spl_object_id($twig)] ?? 0) + 1;
            $second->getEnvironment(new ViewContext());
        });

        Assert::same($runs, [
            \spl_object_id($existing) => 1,
            \spl_object_id($second->getEnvironment(new ViewContext())) => 1,
        ]);
    }

    public function hookSkipsEnvironmentOfAnEngineDroppedInTheSamePass(): void
    {
        $engine = new TwigEngine();
        $first = $engine->withLoader($this->loader());
        $first->getEnvironment(new ViewContext());
        $second = $engine->withLoader($this->loader());
        $second->getEnvironment(new ViewContext());
        $runs = 0;

        $engine->configure(static function () use (&$second, &$runs): void {
            ++$runs;
            $second = null;
        });

        Assert::same($runs, 1);
    }

    #[RunInFiber]
    public function fibersSettingUpTheSameContextShareOneEnvironment(): void
    {
        $calls = 0;
        $engine = (new TwigEngine(configurators: [
            static function () use (&$calls): void {
                ++$calls === 1 and \Fiber::suspend();
            },
        ]))->withLoader($this->loader());
        $dark = self::themes('dark')[0];

        $environments = Coroutine::concurrently(
            first: static fn(): Environment => $engine->getEnvironment($dark),
            second: static fn(): Environment => $engine->getEnvironment($dark),
        );

        Assert::same($calls, 2);
        Assert::same($environments['first'], $environments['second']);
        Assert::same($engine->getEnvironment($dark), $environments['first']);
        Assert::same(self::countHookRuns($engine), 1);
    }

    #[RunInFiber]
    public function configureWorksAfterFibersFinishSettingUpInTheOrderTheyStarted(): void
    {
        $engine = (new TwigEngine(configurators: [
            static fn() => \Fiber::suspend(),
        ]))->withLoader($this->loader());
        [$light, $dark] = self::themes('light', 'dark');

        Coroutine::concurrently(
            static fn(): Environment => $engine->getEnvironment($light),
            static fn(): Environment => $engine->getEnvironment($dark),
        );

        Assert::same(self::countHookRuns($engine), 2);
    }

    #[RunInFiber]
    public function hookAddedFromAnotherFiberReachesEnvironmentBeingSetUp(): void
    {
        $engine = (new TwigEngine(configurators: [
            static fn() => \Fiber::suspend(),
        ]))->withLoader($this->loader());

        $environment = Coroutine::concurrently(
            static fn(): Environment => $engine->getEnvironment(new ViewContext()),
            static fn() => $engine->configure(static fn(Environment $twig) => $twig->addGlobal('mark', true)),
        )[0];

        Assert::true($environment->getGlobals()['mark']);
        Assert::same(self::countHookRuns($engine), 1);
    }

    #[RunInFiber]
    public function hookAddedFromAnotherFiberReachesEnvironmentWhoseHooksAreRunning(): void
    {
        $engine = (new TwigEngine())->withLoader($this->loader());
        $suspended = false;
        $engine->configure(static function () use (&$suspended): void {
            if (!$suspended) {
                $suspended = true;
                \Fiber::suspend();
            }
        });

        $environment = Coroutine::concurrently(
            static fn(): Environment => $engine->getEnvironment(new ViewContext()),
            static fn() => $engine->configure(static fn(Environment $twig) => $twig->addGlobal('mark', true)),
        )[0];

        Assert::true($suspended);
        Assert::true($environment->getGlobals()['mark']);
    }

    #[RunInFiber]
    public function nestedConfigureIsRejectedInAFiber(): void
    {
        $engine = (new TwigEngine())->withLoader($this->loader());
        $engine->getEnvironment(new ViewContext());

        $thrown = self::throws(
            static fn() => $engine->configure(static function () use ($engine): void {
                $engine->configure(static function (): void {});
            }),
            \LogicException::class,
            'cannot be called from a running Twig hook',
        );

        Assert::true($thrown);
        Assert::same(self::countHookRuns($engine), 1);
    }

    #[RunInFiber]
    public function configuratorAskingForItsOwnEnvironmentIsRejectedInAFiber(): void
    {
        $calls = 0;
        $engine = null;
        $engine = (new TwigEngine(configurators: [
            static function () use (&$engine, &$calls): void {
                ++$calls === 1 and $engine?->getEnvironment(new ViewContext());
            },
        ]))->withLoader($this->loader());

        $thrown = self::throws(
            static fn() => $engine->getEnvironment(new ViewContext()),
            \LogicException::class,
            'view context it is setting up',
        );

        Assert::true($thrown);
    }

    public function configuratorMayAskAnotherCloneForTheSameContext(): void
    {
        $calls = 0;
        $other = null;
        $engine = new TwigEngine(configurators: [
            static function () use (&$other, &$calls): void {
                ++$calls === 1 and $other?->getEnvironment(new ViewContext());
            },
        ]);
        $first = $engine->withLoader($this->loader());
        $other = $engine->withLoader($this->loader());

        $environment = $first->getEnvironment(new ViewContext());

        Assert::same($calls, 2);
        Assert::notSame($other->getEnvironment(new ViewContext()), $environment);
    }

    public function hookSkipsEnvironmentsOfADroppedEngine(): void
    {
        $engine = new TwigEngine();
        $clone = $engine->withLoader($this->loader());
        $clone->compile('test', new ViewContext());
        $clone = null;
        $live = $engine->withLoader($this->loader());

        $engine->configure(static fn(Environment $twig) => $twig->addGlobal('brand', 'Spiral'));

        Assert::same($live->getEnvironment(new ViewContext())->getGlobals()['brand'], 'Spiral');
    }

    public function environmentIsNotKeptWhenAConfiguratorThrows(): void
    {
        $calls = 0;
        $engine = (new TwigEngine(configurators: [
            static function () use (&$calls): void {
                ++$calls === 1 and throw new \RuntimeException('First call fails.');
            },
        ]))->withLoader($this->loader());
        $thrown = self::throws(
            static fn() => $engine->getEnvironment(new ViewContext()),
            \RuntimeException::class,
            'First call fails.',
        );

        $environment = $engine->getEnvironment(new ViewContext());

        Assert::true($thrown);
        Assert::same($calls, 2);
        Assert::same($engine->getEnvironment(new ViewContext()), $environment);
        Assert::same(self::countHookRuns($engine), 1);
    }

    public function environmentIsNotKeptWhenAHookThrows(): void
    {
        $calls = 0;
        $engine = (new TwigEngine())->withLoader($this->loader());
        $engine->configure(static function () use (&$calls): void {
            ++$calls === 1 and throw new \RuntimeException('First call fails.');
        });
        $thrown = self::throws(
            static fn() => $engine->getEnvironment(new ViewContext()),
            \RuntimeException::class,
            'First call fails.',
        );

        $environment = $engine->getEnvironment(new ViewContext());

        Assert::true($thrown);
        Assert::same($calls, 2);
        Assert::same($engine->getEnvironment(new ViewContext()), $environment);
        Assert::same(self::countHookRuns($engine), 1);
    }

    public function configureRejectsClosureThatDoesNotTakeAnEnvironment(): never
    {
        Expect::exception(\InvalidArgumentException::class)->withMessageContaining(Environment::class);

        (new TwigEngine())->configure(static fn(string $name) => null);
    }

    public function rejectsClosuresThatCannotTakeAnEnvironmentAlone(): void
    {
        $closures = [
            static function (string|int $twig): void {},
            static function (\Stringable&\Countable $twig): void {},
            static function (Environment $twig, string $required): void {},
            static function (Environment &$twig): void {},
        ];

        foreach ($closures as $closure) {
            $rejected = false;
            try {
                new TwigEngine(configurators: [$closure]);
            } catch (\InvalidArgumentException) {
                $rejected = true;
            }

            Assert::true($rejected);
        }
    }

    public function acceptsClosuresThatCanTakeAnEnvironment(): void
    {
        $engine = (new TwigEngine(configurators: [
            static function (): void {},
            static function ($twig): void {},
            static function (object $twig): void {},
            static function (Environment|string|null $twig, int $optional = 0): void {},
        ]))->withLoader($this->loader());

        $engine->configure(static function (mixed $twig): void {});

        Assert::instanceOf($engine->getEnvironment(new ViewContext()), Environment::class);
    }

    public function sameContextReusesItsEnvironment(): void
    {
        $engine = (new TwigEngine())->withLoader($this->loader());

        $first = $engine->getEnvironment(self::themes('dark')[0]);
        $second = $engine->getEnvironment(self::themes('dark')[0]);

        Assert::same($first, $second);
        Assert::notSame($engine->getEnvironment(self::themes('light')[0]), $first);
    }

    public function withLoaderStartsWithoutEnvironmentsButKeepsConfigurators(): void
    {
        $engine = (new TwigEngine(configurators: [
            static fn(Environment $twig) => $twig->addGlobal('brand', 'Spiral'),
        ]))->withLoader($this->loader());
        $original = $engine->getEnvironment(new ViewContext());

        $clone = $engine->withLoader($this->loader());
        $cloned = $clone->getEnvironment(new ViewContext());

        Assert::notSame($cloned, $original);
        Assert::same($cloned->getGlobals()['brand'], 'Spiral');
    }

    public function stringableValueIsFrozenAsString(): void
    {
        $engine = (new TwigEngine(processors: [new ContextProcessor()]))->withLoader($this->loader());
        $value = new class implements \Stringable {
            public string $value = 'dark';

            public function __toString(): string
            {
                return $this->value;
            }
        };
        $context = (new ViewContext())->withDependency(new ValueDependency('theme', $value));

        $twig = $engine->getEnvironment($context);
        $value->value = 'light';

        Assert::same($twig, $engine->getEnvironment(self::themes('dark')[0]));
        Assert::same($engine->compile('theme', self::themes('dark')[0])->render(), 'dark');
    }

    public function freezingDoesNotEnumerateVariants(): void
    {
        $engine = (new TwigEngine(processors: [new ContextProcessor()]))->withLoader($this->loader());
        $dependency = new class implements DependencyInterface {
            public function getName(): string
            {
                return 'theme';
            }

            public function getValue(): string
            {
                return 'dark';
            }

            public function getVariants(): array
            {
                throw new \LogicException('Variants are not needed to render.');
            }
        };

        $view = $engine->get('theme', (new ViewContext())->withDependency($dependency));

        Assert::same($view->render(), 'dark');
    }

    /**
     * @return list<ContextInterface>
     */
    private static function themes(string ...$themes): array
    {
        return \array_map(
            static fn(string $theme): ContextInterface => (new ViewContext())->withDependency(new ValueDependency('theme', $theme)),
            \array_values($themes),
        );
    }

    /**
     * @return int How many environments a hook added now runs on.
     */
    private static function countHookRuns(TwigEngine $engine): int
    {
        $runs = 0;
        $engine->configure(static function () use (&$runs): void {
            ++$runs;
        });

        return $runs;
    }

    /**
     * Whether the action throws an exception of the class with the message; any other exception propagates.
     *
     * @param class-string<\Throwable> $class
     */
    private static function throws(\Closure $action, string $class, string $message): bool
    {
        try {
            $action();
        } catch (\Throwable $e) {
            return $e instanceof $class && \str_contains($e->getMessage(), $message) ? true : throw $e;
        }

        return false;
    }

    private static function timezone(Environment $twig): string
    {
        return $twig->getExtension(CoreExtension::class)->getTimezone()->getName();
    }

    private function loader(): ViewLoader
    {
        return new ViewLoader(['default' => [__DIR__ . '/../app/views/default']]);
    }
}
