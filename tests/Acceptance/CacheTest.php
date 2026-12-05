<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests\Acceptance;

use Spiral\Twig\Tests\Acceptance\Fixture\ThemeDependency;
use Spiral\Views\Bootloader\ViewsBootloader;
use Testo\Assert;
use Testo\Test;

/**
 * Compiled templates in the view cache directory. Renders that must not see classes compiled earlier
 * run in a fresh PHP process.
 */
#[Test]
final class CacheTest extends AcceptanceCase
{
    public function writesCompiledTemplatesWhenCacheIsEnabled(): void
    {
        $this->project->enableCache()->view('page.twig', 'cached {{ n }}');

        Assert::same($this->render('page', ['n' => 1]), 'cached 1');
        Assert::count($this->project->cachedFiles(), 1);
    }

    public function writesNothingWhenCacheIsDisabled(): void
    {
        $this->project->view('page.twig', 'not cached');

        Assert::same($this->render('page'), 'not cached');
        Assert::count($this->project->cachedFiles(), 0);
    }

    public function writesToTwigCacheOptionWhenViewCacheIsDisabled(): void
    {
        $this->project
            ->config('views/twig', "return ['options' => ['cache' => directory('root') . 'twig-cache']];")
            ->view('page.twig', 'twig cache');

        Assert::same($this->render('page'), 'twig cache');
        Assert::count($this->twigCacheFiles(), 1);
        Assert::count($this->project->cachedFiles(), 0);
    }

    public function viewCacheTakesPrecedenceOverTwigCacheOption(): void
    {
        $this->project
            ->enableCache()
            ->config('views/twig', "return ['options' => ['cache' => directory('root') . 'twig-cache']];")
            ->view('page.twig', 'view cache');

        Assert::same($this->render('page'), 'view cache');
        Assert::count($this->project->cachedFiles(), 1);
        Assert::count($this->twigCacheFiles(), 0);
    }

    public function servesCompiledTemplateAfterRestartUntilReset(): void
    {
        $this->project
            ->enableCache()
            // spiral/views resets only the context variants it can enumerate: with no dependency there are none.
            ->config('views', \sprintf("return ['dependencies' => [%s::class]];", ThemeDependency::class))
            ->view('page.twig', 'v1 {{ n }}');
        $this->assertSubprocessRenders('page', ['n' => 1], 'v1 1');

        $this->project->view('page.twig', 'v2 {{ n }}');
        \touch($this->project->path('app/views/page.twig'), \time() + 60);
        // Without `auto_reload` the compiled template is trusted as is.
        $this->assertSubprocessRenders('page', ['n' => 2], 'v1 2');

        $this->views()->reset('page');
        Assert::count($this->project->cachedFiles(), 0);
        $this->assertSubprocessRenders('page', ['n' => 3], 'v2 3');
    }

    public function recompilesChangedTemplateWithAutoReload(): void
    {
        $this->project
            ->enableCache()
            ->config('views/twig', "return ['options' => ['auto_reload' => true]];")
            ->view('page.twig', 'v1');
        $this->assertSubprocessRenders('page', [], 'v1');

        $this->project->view('page.twig', 'v2');
        \touch($this->project->path('app/views/page.twig'), \time() + 60);

        $this->assertSubprocessRenders('page', [], 'v2');
    }

    public function warmsUpEveryContextVariant(): void
    {
        $this->project->enableCache()->view('page.twig', '@{theme}');
        $this->container()->get(ViewsBootloader::class)->addCacheDependency(ThemeDependency::class);

        $this->views()->compile('page');

        Assert::count($this->project->cachedFiles(), 2);
    }

    public function compiledTemplateKeepsPartialsSeparate(): void
    {
        $this->project
            ->enableCache()
            ->view('layout.twig', '[{% block body %}{% endblock %}]')
            ->view('partial.twig', 'partial')
            ->view('page.twig', '{% extends "layout" %}{% block body %}{% include "partial" %}{% endblock %}');

        $this->assertSubprocessRenders('page', [], '[partial]');
        Assert::count($this->project->cachedFiles(), 3);
    }

    public function resetsViewWhenCacheIsDisabled(): void
    {
        $this->project
            ->config('views', \sprintf("return ['dependencies' => [%s::class]];", ThemeDependency::class))
            ->view('page.twig', 'x');

        $this->views()->reset('page');

        Assert::same($this->render('page'), 'x');
    }

    /**
     * @return list<string> Compiled templates Twig's `FilesystemCache` wrote under `twig-cache`.
     */
    private function twigCacheFiles(): array
    {
        return \glob($this->project->path('twig-cache') . '/*/*.php') ?: [];
    }

    private function assertSubprocessRenders(string $view, array $data, string $expected): void
    {
        [$code, $stdout, $stderr] = $this->project->renderInSubprocess($view, $data);

        Assert::same($code, 0, $stderr);
        Assert::same($stdout, $expected);
    }
}
