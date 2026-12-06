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

        try {
            $engine->configure(static fn(Environment $twig) => $twig->addFunction(new TwigFunction('brand', static fn(): string => 'Spiral')));
            Assert::fail('Twig accepted a new function after loading a template.');
        } catch (\LogicException) {
        }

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
        try {
            $engine->getEnvironment(new ViewContext());
            Assert::fail('The configurator did not throw.');
        } catch (\RuntimeException) {
        }

        $environment = $engine->getEnvironment(new ViewContext());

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
        try {
            $engine->getEnvironment(new ViewContext());
            Assert::fail('The hook did not throw.');
        } catch (\RuntimeException) {
        }

        $environment = $engine->getEnvironment(new ViewContext());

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

    private static function timezone(Environment $twig): string
    {
        return $twig->getExtension(CoreExtension::class)->getTimezone()->getName();
    }

    private function loader(): ViewLoader
    {
        return new ViewLoader(['default' => [__DIR__ . '/../app/views/default']]);
    }
}
