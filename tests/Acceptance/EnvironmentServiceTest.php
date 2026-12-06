<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests\Acceptance;

use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use Spiral\Bootloader\Views\TranslatedCacheBootloader;
use Spiral\Core\Container\Autowire;
use Spiral\Translator\TranslatorInterface;
use Spiral\Twig\Bootloader\TwigBootloader;
use Spiral\Twig\Exception\ConfigException;
use Spiral\Twig\Tests\Acceptance\Fixture\EngineAwareExtension;
use Spiral\Twig\Tests\Acceptance\Fixture\EnvironmentAwareConfigurator;
use Spiral\Twig\Tests\Acceptance\Fixture\EnvironmentAwareExtension;
use Spiral\Twig\Tests\Acceptance\Fixture\EnvironmentAwareProcessor;
use Spiral\Twig\Tests\Acceptance\Fixture\IndirectEnvironmentExtension;
use Spiral\Twig\Tests\Acceptance\Fixture\ThemeDependency;
use Spiral\Twig\Tests\Acceptance\Fixture\ViewManagerAwareExtension;
use Spiral\Twig\Tests\Acceptance\Fixture\ViewsAwareExtension;
use Spiral\Twig\Tests\Acceptance\Fixture\ViewsDecorator;
use Spiral\Twig\TwigEngine;
use Spiral\Views\Bootloader\ViewsBootloader;
use Spiral\Views\Config\ViewsConfig;
use Spiral\Views\Context\ValueDependency;
use Spiral\Views\Exception\EngineException;
use Spiral\Views\GlobalVariables;
use Spiral\Views\ViewManager;
use Spiral\Views\ViewsInterface;
use Testo\Assert;
use Testo\Test;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\TwigFunction;

/**
 * `Twig\Environment` from the container is the environment `ViewsInterface` renders through in the view context
 * active when it is requested.
 */
#[Test]
final class EnvironmentServiceTest extends AcceptanceCase
{
    private const BUILDING = 'cannot be resolved while the Twig engine is being created';
    private const SECOND_ENGINE = 'is being created while the configured one is being built';

    public function environmentFollowsTheActiveLocale(): void
    {
        $this->localizedProject();

        $english = $this->environmentIn('en');
        $russian = $this->environmentIn('ru');

        Assert::notSame($english, $russian);
        Assert::same($english->createTemplate('{% include "page" %}')->render(), 'Title: Welcome');
        Assert::same($russian->createTemplate('{% include "page" %}')->render(), 'Заголовок: Добро пожаловать');
        Assert::same($russian->render('greeting'), 'Добро пожаловать');
        Assert::same($russian->createTemplate('[[Welcome]]')->render(), '[[Welcome]]');
    }

    public function environmentIsTheOneViewsRenderThrough(): void
    {
        $this->localizedProject();
        $created = 0;
        $this->container()->get(TwigEngine::class)->configure(static function () use (&$created): void {
            ++$created;
        });
        $this->container()->get(TranslatorInterface::class)->setLocale('ru');
        $this->render('page');

        $environment = $this->container()->get(Environment::class);

        Assert::same($created, 1);
        Assert::same($environment, $this->container()->get(Environment::class));
    }

    public function configuratorAndHookReachTheEnvironment(): void
    {
        $this->container()->get(TwigBootloader::class)->addConfigurator(static function (Environment $twig): void {
            $twig->addFunction(new TwigFunction('brand', static fn(): string => 'Spiral'));
            $twig->addGlobal('user', 'guest');
        });
        $this->container()->get(TwigEngine::class)->configure(
            static fn(Environment $twig) => $twig->addGlobal('user', 'Anton'),
        );

        $environment = $this->container()->get(Environment::class);

        Assert::same($environment->createTemplate('{{ brand() }}: {{ user }}')->render(), 'Spiral: Anton');
    }

    public function failsWithoutTwigEngine(): void
    {
        $container = $this->container();
        $container->bindSingleton(
            ViewsInterface::class,
            new ViewManager(new ViewsConfig(['engines' => []]), new GlobalVariables(), $container),
        );

        $thrown = null;
        try {
            $container->get(Environment::class);
        } catch (\Throwable $thrown) {
        }

        Assert::true($container->has(Environment::class));
        Assert::instanceOf($thrown, NotFoundExceptionInterface::class);
        Assert::instanceOf($thrown->getPrevious(), EngineException::class);
        Assert::string($thrown->getPrevious()->getMessage())->contains(TwigEngine::class)->contains(Environment::class);
    }

    public function failsWhenViewsAreDecoratedAndViewManagerIsUnavailable(): void
    {
        $container = $this->container();
        $container->bind(ViewManager::class, static fn(): never => throw new \RuntimeException('Unavailable.'));
        $container->bindSingleton(ViewsInterface::class, new ViewsDecorator(
            new ViewManager(new ViewsConfig(['engines' => []]), new GlobalVariables(), $container),
        ));

        $e = $this->catch(static fn() => $container->get(Environment::class), EngineException::class);

        Assert::string($e->getMessage())
            ->contains(ViewManager::class . ' is not available: ')
            ->contains('Unavailable.')
            ->contains(Environment::class);
        Assert::instanceOf($e->getPrevious(), ContainerExceptionInterface::class);
    }

    public function failsWhenViewsAreDecoratedAndViewManagerResolvesToAnotherType(): void
    {
        $container = $this->container();
        $container->bindSingleton(ViewManager::class, new \ArrayObject());
        $container->bindSingleton(ViewsInterface::class, new ViewsDecorator(
            new ViewManager(new ViewsConfig(['engines' => []]), new GlobalVariables(), $container),
        ));

        $e = $this->catch(static fn() => $container->get(Environment::class), EngineException::class);

        Assert::string($e->getMessage())->contains(ViewManager::class . ' resolves to ArrayObject.');
    }

    public function decoratedViewsGiveTheEnvironmentOfViewManager(): void
    {
        $this->project->view('page.twig', '@{theme}');
        $container = $this->container();
        $container->get(ViewsBootloader::class)->addCacheDependency(ThemeDependency::class);
        $manager = $container->get(ViewManager::class);
        $container->bindSingleton(ViewsInterface::class, new ViewsDecorator($manager));
        $manager->addDependency(new ValueDependency('theme', 'dark'));

        $environment = $container->get(Environment::class);

        Assert::same($environment, $this->twigEngineOf($manager)->getEnvironment($manager->getContext()));
        Assert::same($environment->render('page'), 'dark');
    }

    public function environmentOfTheFirstTwigEngine(): void
    {
        $this->project->view('page.twig', '[{{ missing }}]');
        $manager = $this->container()->get(ViewManager::class);
        $manager->addEngine(new TwigEngine(options: ['strict_variables' => true]));

        $environment = $this->container()->get(Environment::class);

        Assert::false($environment->isStrictVariables());
        Assert::same($this->render('page'), '[]');
    }

    public function configuratorCannotResolveTheEnvironmentItSetsUp(): void
    {
        $this->project->view('page.twig', 'x');
        $container = $this->container();
        $container->get(TwigBootloader::class)->addConfigurator(
            static fn(Environment $twig) => $container->get(Environment::class),
        );

        $e = $this->catch(fn() => $this->render('page'), \LogicException::class);

        Assert::string($e->getMessage())->contains('cannot use the environment');
    }

    public function environmentInAConstructorFailsWhenTheEngineIsResolvedFirst(): void
    {
        $this->container()->get(TwigBootloader::class)->addExtension(EnvironmentAwareExtension::class);

        $e = $this->catch(fn() => $this->container()->get(TwigEngine::class), ConfigException::class);

        Assert::string($e->getMessage())->contains(self::BUILDING);
    }

    public function environmentInAConstructorFailsWhenViewsAreResolvedFirst(): void
    {
        $this->container()->get(TwigBootloader::class)->addExtension(EnvironmentAwareExtension::class);

        $e = $this->catch(fn() => $this->container()->get(ViewsInterface::class), ConfigException::class);

        Assert::string($e->getMessage())->contains(self::BUILDING);
    }

    public function environmentInAConstructorFailsWhenViewManagerIsResolvedFirst(): void
    {
        $this->container()->get(TwigBootloader::class)->addExtension(EnvironmentAwareExtension::class);

        $e = $this->catch(fn() => $this->container()->get(ViewManager::class), ConfigException::class);

        Assert::string($e->getMessage())->contains(self::BUILDING);
    }

    public function environmentInAConstructorFailsWhenTheEnvironmentIsResolvedFirst(): void
    {
        $this->container()->get(TwigBootloader::class)->addExtension(EnvironmentAwareExtension::class);

        // The container disables the `Twig\Environment` binding while it runs, so the nested request autowires the
        // class itself and fails on its loader; the resolving trace names the extension.
        $e = $this->catch(fn() => $this->container()->get(Environment::class), ContainerExceptionInterface::class);

        Assert::string($e->getMessage())->contains(EnvironmentAwareExtension::class);
        Assert::string($e->getMessage())->contains("Can't autowire `Twig\\Loader\\LoaderInterface`");
    }

    public function environmentInAConfiguratorConstructorFails(): void
    {
        $this->container()->get(TwigBootloader::class)->addConfigurator(EnvironmentAwareConfigurator::class);

        $e = $this->catch(fn() => $this->container()->get(TwigEngine::class), ConfigException::class);

        Assert::string($e->getMessage())->contains(self::BUILDING);
    }

    public function environmentNeededIndirectlyFailsWhenTheEngineIsResolvedFirst(): void
    {
        $this->container()->get(TwigBootloader::class)->addExtension(IndirectEnvironmentExtension::class);

        $e = $this->catch(fn() => $this->container()->get(TwigEngine::class), ConfigException::class);

        Assert::string($e->getMessage())->contains(self::BUILDING);
    }

    public function environmentNeededIndirectlyFailsWhenViewsAreResolvedFirst(): void
    {
        $this->container()->get(TwigBootloader::class)->addExtension(IndirectEnvironmentExtension::class);

        $e = $this->catch(fn() => $this->container()->get(ViewsInterface::class), ConfigException::class);

        Assert::string($e->getMessage())->contains(self::BUILDING);
    }

    public function environmentNeededIndirectlyFailsWhenTheEnvironmentIsResolvedFirst(): void
    {
        $this->container()->get(TwigBootloader::class)->addExtension(IndirectEnvironmentExtension::class);

        $e = $this->catch(fn() => $this->container()->get(Environment::class), ContainerExceptionInterface::class);

        Assert::string($e->getMessage())->contains(IndirectEnvironmentExtension::class);
    }

    public function viewsInAConstructorFailWhenTheEngineIsResolvedFirst(): void
    {
        $this->container()->get(TwigBootloader::class)->addExtension(ViewsAwareExtension::class);

        $e = $this->catch(fn() => $this->container()->get(TwigEngine::class), ConfigException::class);

        Assert::string($e->getMessage())->contains(self::SECOND_ENGINE);
    }

    public function viewsInAConstructorFailWhenViewManagerIsResolvedFirst(): void
    {
        $this->container()->get(TwigBootloader::class)->addExtension(ViewsAwareExtension::class);

        $e = $this->catch(fn() => $this->container()->get(ViewManager::class), ConfigException::class);

        Assert::string($e->getMessage())->contains(self::SECOND_ENGINE);
    }

    public function viewManagerInAConstructorFailsWhenTheEngineIsResolvedFirst(): void
    {
        $this->container()->get(TwigBootloader::class)->addExtension(ViewManagerAwareExtension::class);

        $e = $this->catch(fn() => $this->container()->get(TwigEngine::class), ConfigException::class);

        Assert::string($e->getMessage())->contains(self::SECOND_ENGINE);
    }

    public function viewManagerInAConstructorFailsWhenViewsAreResolvedFirst(): void
    {
        $this->container()->get(TwigBootloader::class)->addExtension(ViewManagerAwareExtension::class);

        $e = $this->catch(fn() => $this->container()->get(ViewsInterface::class), ConfigException::class);

        Assert::string($e->getMessage())->contains(self::SECOND_ENGINE);
    }

    public function viewsInAConstructorFailWithTheContainerErrorWhenViewsAreResolvedFirst(): void
    {
        $this->container()->get(TwigBootloader::class)->addExtension(ViewsAwareExtension::class);

        $e = $this->catch(fn() => $this->container()->get(ViewsInterface::class), ContainerExceptionInterface::class);

        Assert::string($e->getMessage())->contains("Can't autowire `" . ViewsInterface::class . '`');
    }

    public function environmentInAProcessorConstructorFails(): void
    {
        $this->container()->get(TwigBootloader::class)->addProcessor(EnvironmentAwareProcessor::class);

        $e = $this->catch(fn() => $this->container()->get(TwigEngine::class), ConfigException::class);

        Assert::string($e->getMessage())->contains(self::BUILDING);
    }

    public function engineInAConstructorFails(): void
    {
        $this->container()->get(TwigBootloader::class)->addExtension(EngineAwareExtension::class);

        $e = $this->catch(fn() => $this->container()->get(TwigEngine::class), ConfigException::class);

        Assert::string($e->getMessage())->contains(self::SECOND_ENGINE);
        Assert::string($e->getMessage())->contains(TwigEngine::class);
    }

    public function engineCanBeConstructedAfterAFailedBuild(): void
    {
        $this->container()->get(TwigBootloader::class)->addExtension(ViewsAwareExtension::class);
        $this->catch(fn() => $this->container()->get(TwigEngine::class), ConfigException::class);

        $engine = new TwigEngine();

        Assert::instanceOf($engine, TwigEngine::class);
    }

    public function viewsInAConstructorLeaveNoViewsWithAnUnconfiguredEngine(): void
    {
        $this->project->view('page.twig', '{{ get("marker") }}');
        $container = $this->container();
        $container->bind('marker', static fn(): string => 'configured');
        $container->get(TwigBootloader::class)->addExtension(ViewsAwareExtension::class);

        $this->catch(fn() => $container->get(TwigEngine::class), ConfigException::class);
        $e = $this->catch(fn() => $this->render('page'), ContainerExceptionInterface::class);

        Assert::string($e->getMessage())->contains(ViewsAwareExtension::class);
    }

    public function failedEngineLeavesNoViewsWithAnUnconfiguredEngine(): void
    {
        $this->project->view('page.twig', '{{ get("marker") }}');
        $container = $this->container();
        $container->bind('marker', static fn(): string => 'configured');
        $container->get(TwigBootloader::class)->addExtension(IndirectEnvironmentExtension::class);

        $this->catch(fn() => $container->get(TwigEngine::class), ConfigException::class);
        $e = $this->catch(fn() => $this->render('page'), ConfigException::class);

        Assert::string($e->getMessage())->contains(self::BUILDING);
    }

    public function extensionTakesAnEnvironmentTheAppBindsItself(): void
    {
        $this->project->view('page.twig', 'ok');
        $container = $this->container();
        $container->bindSingleton(Environment::class, static fn(): Environment => new Environment(new ArrayLoader()));
        $container->get(TwigBootloader::class)->addExtension(EnvironmentAwareExtension::class);

        Assert::same($this->render('page'), 'ok');
    }

    public function extensionTakesAnEnvironmentPassedThroughAutowire(): void
    {
        $this->project->view('page.twig', 'ok');
        $this->container()->get(TwigBootloader::class)->addExtension(
            new Autowire(EnvironmentAwareExtension::class, ['environment' => new Environment(new ArrayLoader())]),
        );

        Assert::same($this->render('page'), 'ok');
    }

    /**
     * @template T of \Throwable
     * @param class-string<T> $class
     * @return T The exception thrown by the action, or the one it wraps.
     */
    private function catch(\Closure $action, string $class): \Throwable
    {
        $thrown = null;
        try {
            $action();
        } catch (\Throwable $thrown) {
        }

        for ($e = $thrown; $e !== null; $e = $e->getPrevious()) {
            if ($e instanceof $class) {
                return $e;
            }
        }

        Assert::fail(\sprintf('An %s was expected, got %s.', $class, \get_debug_type($thrown)));
    }

    private function twigEngineOf(ViewManager $manager): TwigEngine
    {
        foreach ($manager->getEngines() as $engine) {
            if ($engine instanceof TwigEngine) {
                return $engine;
            }
        }

        Assert::fail('ViewManager has no Twig engine.');
    }

    private function localizedProject(): void
    {
        $this->project
            ->withBootloaders(TranslatedCacheBootloader::class)
            ->config('translator', "return ['locale' => 'en', 'autoRegister' => false];")
            ->locale('ru', 'messages', ['Title' => 'Заголовок', 'Welcome' => 'Добро пожаловать'])
            ->view('greeting.twig', '[[Welcome]]')
            ->view('page.twig', '[[Title]]: {% include "greeting" %}');
    }

    private function environmentIn(string $locale): Environment
    {
        $this->container()->get(TranslatorInterface::class)->setLocale($locale);

        return $this->container()->get(Environment::class);
    }
}
