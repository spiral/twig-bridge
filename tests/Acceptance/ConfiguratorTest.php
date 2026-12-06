<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests\Acceptance;

use Spiral\Core\Container\Autowire;
use Spiral\Twig\Bootloader\TwigBootloader;
use Spiral\Twig\Exception\ConfigException;
use Spiral\Twig\Exception\SyntaxException;
use Spiral\Twig\Tests\Acceptance\Fixture\ShoutConfigurator;
use Spiral\Twig\Tests\Acceptance\Fixture\ThemeDependency;
use Spiral\Twig\TwigEngine;
use Spiral\Views\Bootloader\ViewsBootloader;
use Spiral\Views\Context\ValueDependency;
use Spiral\Views\ViewManager;
use Testo\Assert;
use Testo\Expect;
use Testo\Test;
use Twig\Environment;
use Twig\Extension\CoreExtension;
use Twig\TwigFunction;

/**
 * Twig set up through configurators and hooks reaches every view context, not only the first one rendered.
 */
#[Test]
final class ConfiguratorTest extends AcceptanceCase
{
    public function configuratorFromBootloaderAppliesInEveryContext(): void
    {
        $this->project->view('page.twig', '@{theme}: {{ brand() }} {{ date|date("H:i") }}');
        $this->container()->get(TwigBootloader::class)->addConfigurator(static function (Environment $twig): void {
            $twig->addFunction(new TwigFunction('brand', static fn(): string => 'Spiral'));
            $twig->getExtension(CoreExtension::class)->setTimezone('Europe/Paris');
        });

        $date = new \DateTimeImmutable('2021-06-01 00:00', new \DateTimeZone('UTC'));

        Assert::same($this->renderInTheme('light', 'page', ['date' => $date]), 'light: Spiral 02:00');
        Assert::same($this->renderInTheme('dark', 'page', ['date' => $date]), 'dark: Spiral 02:00');
    }

    public function configuratorsFromConfigFileApplyInEveryContext(): void
    {
        $this->project
            ->config('views/twig', \sprintf(
                "return ['configurators' => [%s::class, new %s(%s::class, ['name' => 'ask', 'mark' => '?'])]];",
                ShoutConfigurator::class,
                Autowire::class,
                ShoutConfigurator::class,
            ))
            ->view('page.twig', '{{ "@{theme}"|shout }} {{ "@{theme}"|ask }}');

        Assert::same($this->renderInTheme('light', 'page'), 'LIGHT! LIGHT?');
        Assert::same($this->renderInTheme('dark', 'page'), 'DARK! DARK?');
    }

    public function rejectsConfiguratorOfWrongType(): void
    {
        $this->project
            ->config('views/twig', \sprintf("return ['configurators' => [%s::class]];", \ArrayObject::class))
            ->view('page.twig', 'x');

        $e = null;
        try {
            $this->render('page');
        } catch (\Throwable $e) {
        }

        Assert::notNull($e, 'An exception was expected.');
        $chain = [];
        for ($i = $e; $i !== null; $i = $i->getPrevious()) {
            $chain[] = $i::class;
        }
        Assert::contains($chain, ConfigException::class);
    }

    public function hookOnContainerEngineReachesViewsCreatedBefore(): void
    {
        $this->project->view('page.twig', '@{theme}: {{ date|date("H:i") }}');
        $date = new \DateTimeImmutable('2021-06-01 00:00', new \DateTimeZone('UTC'));
        Assert::same($this->renderInTheme('light', 'page', ['date' => $date]), 'light: 00:00');

        $this->container()->get(TwigEngine::class)->configure(
            static fn(Environment $twig) => $twig->getExtension(CoreExtension::class)->setTimezone('Asia/Tokyo'),
        );

        Assert::same($this->renderInTheme('light', 'page', ['date' => $date]), 'light: 09:00');
        Assert::same($this->renderInTheme('dark', 'page', ['date' => $date]), 'dark: 09:00');
    }

    public function hookSetsValuesOfDeclaredGlobals(): void
    {
        $this->project->view('page.twig', '@{theme}: {{ user }}');
        $this->container()->get(TwigBootloader::class)->addConfigurator(
            static fn(Environment $twig) => $twig->addGlobal('user', 'guest'),
        );
        Assert::same($this->renderInTheme('light', 'page'), 'light: guest');

        $this->container()->get(TwigEngine::class)->configure(
            static fn(Environment $twig) => $twig->addGlobal('user', 'Anton'),
        );

        Assert::same($this->renderInTheme('light', 'page'), 'light: Anton');
        Assert::same($this->renderInTheme('dark', 'page'), 'dark: Anton');
    }

    public function hookSetsGlobalSeenByCachedView(): void
    {
        $this->project
            ->enableCache()
            ->view('page.twig', '{{ user }}');
        $this->container()->get(TwigBootloader::class)->addConfigurator(
            static fn(Environment $twig) => $twig->addGlobal('user', 'guest'),
        );
        $views = $this->container()->get(ViewManager::class);
        $view = $views->get('page');
        Assert::same($view->render(), 'guest');

        $this->container()->get(TwigEngine::class)->configure(
            static fn(Environment $twig) => $twig->addGlobal('user', 'Anton'),
        );

        Assert::same($views->get('page'), $view);
        Assert::same($views->render('page'), 'Anton');
    }

    public function configuratorObjectFromBootloaderAppliesInEveryContext(): void
    {
        $this->project->view('page.twig', '{{ "@{theme}"|shout }}');
        $this->container()->get(TwigBootloader::class)->addConfigurator(new ShoutConfigurator(mark: '.'));

        Assert::same($this->renderInTheme('light', 'page'), 'LIGHT.');
        Assert::same($this->renderInTheme('dark', 'page'), 'DARK.');
    }

    public function closureFromConfigFileAppliesInEveryContext(): void
    {
        $this->project
            ->config('views/twig', "return ['configurators' => [static fn(\\Twig\\Environment \$twig) => \$twig->addGlobal('brand', 'Spiral')]];")
            ->view('page.twig', '@{theme}: {{ brand }}');

        Assert::same($this->renderInTheme('light', 'page'), 'light: Spiral');
        Assert::same($this->renderInTheme('dark', 'page'), 'dark: Spiral');
    }

    public function structuralHookAfterFirstRenderThrowsAndIsNotKept(): void
    {
        $this->project->view('page.twig', '@{theme}: {{ brand() }}');
        $this->project->view('plain.twig', '@{theme}');
        Assert::same($this->renderInTheme('light', 'plain'), 'light');

        $thrown = false;
        try {
            $this->container()->get(TwigEngine::class)->configure(
                static fn(Environment $twig) => $twig->addFunction(new TwigFunction('brand', static fn(): string => 'Spiral')),
            );
        } catch (\LogicException) {
            $thrown = true;
        }
        Assert::true($thrown, 'Twig accepted a new function after initializing its extensions.');

        Expect::exception(SyntaxException::class)->withMessageContaining('brand');

        $this->renderInTheme('dark', 'page');
    }

    public function compileWarmsUpEveryVariantWithConfigurators(): void
    {
        $this->project
            ->enableCache()
            ->view('page.twig', '{{ "@{theme}"|shout }}');
        $this->container()->get(ViewsBootloader::class)->addCacheDependency(ThemeDependency::class);
        $this->container()->get(TwigBootloader::class)->addConfigurator(ShoutConfigurator::class);
        $views = $this->container()->get(ViewManager::class);

        $views->compile('page');

        Assert::count($this->project->cachedFiles(), 2);
        Assert::same($views->render('page'), 'LIGHT!');
        Assert::same($this->renderInTheme('dark', 'page'), 'DARK!');
    }

    /**
     * Renders through `ViewManager` with the `theme` dependency set to the given value.
     */
    private function renderInTheme(string $theme, string $view, array $data = []): string
    {
        $views = $this->container()->get(ViewManager::class);
        $views->addDependency(new ValueDependency('theme', $theme));

        return $views->render($view, $data);
    }
}
