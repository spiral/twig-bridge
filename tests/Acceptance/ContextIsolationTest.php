<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests\Acceptance;

use Spiral\Bootloader\Views\TranslatedCacheBootloader;
use Spiral\Translator\TranslatorInterface;
use Spiral\Twig\Tests\Acceptance\Fixture\ThemeDependency;
use Spiral\Views\Bootloader\ViewsBootloader;
use Spiral\Views\Context\ValueDependency;
use Spiral\Views\ViewInterface;
use Spiral\Views\ViewManager;
use Testo\Assert;
use Testo\Fiber\Coroutine;
use Testo\Fiber\RunInFiber;
use Testo\Test;

/**
 * A view keeps the context it was compiled for: templates it pulls in while rendering
 * (`include`, `extends`) resolve in that context, whatever context was requested or activated since.
 */
#[Test]
final class ContextIsolationTest extends AcceptanceCase
{
    public function viewKeepsItsLocaleAfterAnotherLocaleIsRequested(): void
    {
        $this->localizedPage();

        $english = $this->viewIn('en');
        $russian = $this->viewIn('ru');

        Assert::same($english->render(), 'Title: Welcome');
        Assert::same($russian->render(), 'Заголовок: Добро пожаловать');
    }

    #[RunInFiber]
    public function concurrentRequestsKeepTheirOwnLocale(): void
    {
        $this->localizedPage();

        $results = Coroutine::concurrently(
            en: function (): string {
                $view = $this->viewIn('en');
                // The Russian request switches the locale and renders while this one waits to render.
                \Fiber::suspend();

                return $view->render();
            },
            ru: fn(): string => $this->viewIn('ru')->render(),
        );

        Assert::same($results['en'], 'Title: Welcome');
        Assert::same($results['ru'], 'Заголовок: Добро пожаловать');
    }

    public function viewKeepsItsContextValueAfterAnotherValueIsRequested(): void
    {
        $this->project
            ->view('badge.twig', '@{theme}')
            ->view('page.twig', '@{theme}: {% include "badge" %}');
        $this->container()->get(ViewsBootloader::class)->addCacheDependency(ThemeDependency::class);
        $views = $this->container()->get(ViewManager::class);

        $light = $views->get('page');
        $views->addDependency(new ValueDependency('theme', 'dark'));
        $dark = $views->get('page');

        Assert::same($light->render(), 'light: light');
        Assert::same($dark->render(), 'dark: dark');
    }

    public function layoutKeepsTheContextOfTheView(): void
    {
        $this->project
            ->view('layout.twig', '@{theme} [{% block body %}{% endblock %}]')
            ->view('page.twig', '{% extends "layout" %}{% block body %}@{theme}{% endblock %}');

        [$light, $dark] = $this->viewsInThemes('page');

        Assert::same($light->render(), 'light [light]');
        Assert::same($dark->render(), 'dark [dark]');
    }

    public function embeddedTemplateKeepsTheContextOfTheView(): void
    {
        $this->project
            ->view('card.twig', '<@{theme}>{% block content %}{% endblock %}</@{theme}>')
            ->view('page.twig', '@{theme}: {% embed "card" %}{% block content %}@{theme}{% endblock %}{% endembed %}');

        [$light, $dark] = $this->viewsInThemes('page');

        Assert::same($light->render(), 'light: <light>light</light>');
        Assert::same($dark->render(), 'dark: <dark>dark</dark>');
    }

    /**
     * @return array{ViewInterface, ViewInterface} The view compiled under `theme=light`, then under `theme=dark`.
     */
    private function viewsInThemes(string $view): array
    {
        $this->container()->get(ViewsBootloader::class)->addCacheDependency(ThemeDependency::class);
        $views = $this->container()->get(ViewManager::class);

        $light = $views->get($view);
        $views->addDependency(new ValueDependency('theme', 'dark'));

        return [$light, $views->get($view)];
    }

    private function localizedPage(): void
    {
        $this->project
            ->withBootloaders(TranslatedCacheBootloader::class)
            ->config('translator', "return ['locale' => 'en', 'autoRegister' => false];")
            ->locale('ru', 'messages', ['Title' => 'Заголовок', 'Welcome' => 'Добро пожаловать'])
            ->view('greeting.twig', '[[Welcome]]')
            ->view('page.twig', '[[Title]]: {% include "greeting" %}');
    }

    private function viewIn(string $locale): ViewInterface
    {
        $this->container()->get(TranslatorInterface::class)->setLocale($locale);

        return $this->views()->get('page');
    }
}
