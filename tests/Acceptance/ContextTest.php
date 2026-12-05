<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests\Acceptance;

use Spiral\Bootloader\Views\TranslatedCacheBootloader;
use Spiral\Translator\TranslatorInterface;
use Spiral\Twig\Bootloader\TwigBootloader;
use Spiral\Twig\Tests\Acceptance\Fixture\ThemeDependency;
use Spiral\Twig\Tests\Acceptance\Fixture\UppercaseProcessor;
use Spiral\Views\Bootloader\ViewsBootloader;
use Spiral\Views\Context\ValueDependency;
use Spiral\Views\ViewManager;
use Testo\Assert;
use Testo\Test;

/**
 * Source processors: compile-time substitutions that depend on the view context.
 */
#[Test]
final class ContextTest extends AcceptanceCase
{
    public function injectsContextValuesAtCompileTime(): void
    {
        $this->project->view('theme.twig', 'theme=@{theme}, user={{ user }}');
        $this->container()->get(ViewsBootloader::class)->addCacheDependency(ThemeDependency::class);

        Assert::same($this->render('theme', ['user' => 'u']), 'theme=light, user=u');
    }

    public function compilesSeparateVariantPerContextValue(): void
    {
        $this->project->view('theme.twig', '@{theme}');
        $this->container()->get(ViewsBootloader::class)->addCacheDependency(ThemeDependency::class);

        $views = $this->container()->get(ViewManager::class);
        Assert::same($views->render('theme'), 'light');

        $views->addDependency(new ValueDependency('theme', 'dark'));
        Assert::same($views->render('theme'), 'dark');
    }

    public function translatesLocaleBlocksWithActiveLocale(): void
    {
        $this->project
            ->withBootloaders(TranslatedCacheBootloader::class)
            ->config('translator', "return ['locale' => 'en', 'autoRegister' => false];")
            ->locale('ru', 'messages', ['Welcome' => 'Добро пожаловать'])
            ->view('welcome.twig', '[[Welcome]], {{ name }}');

        Assert::same($this->render('welcome', ['name' => 'Anton']), 'Welcome, Anton');

        $this->container()->get(TranslatorInterface::class)->setLocale('ru');
        Assert::same($this->render('welcome', ['name' => 'Антон']), 'Добро пожаловать, Антон');
    }

    public function appliesCustomProcessor(): void
    {
        $this->project->view('page.twig', 'shout:{{ "quiet" }}');
        $this->container()->get(TwigBootloader::class)->addProcessor(UppercaseProcessor::class);

        Assert::same($this->render('page'), 'SHOUT:quiet');
    }

    public function appliesProcessorsListedInConfig(): void
    {
        $this->project
            ->config('views/twig', \sprintf("return ['processors' => [%s::class]];", UppercaseProcessor::class))
            ->view('page.twig', 'shout:@{theme}');

        // The config file replaces the default processor list, so `@{...}` stays as is.
        Assert::same($this->render('page'), 'SHOUT:@{THEME}');
    }

    public function appliesProcessorsToIncludedTemplates(): void
    {
        $this->project
            ->view('partial.twig', '@{theme}')
            ->view('page.twig', '{% include "partial" %}');
        $this->container()->get(ViewsBootloader::class)->addCacheDependency(ThemeDependency::class);

        Assert::same($this->render('page'), 'light');
    }
}
