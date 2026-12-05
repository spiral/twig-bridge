<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests\Acceptance;

use Spiral\Views\Bootloader\ViewsBootloader;
use Testo\Assert;
use Testo\Test;

#[Test]
final class RenderingTest extends AcceptanceCase
{
    public function rendersViewFromDefaultNamespace(): void
    {
        $this->project->view('hello.twig', 'Hello, {{ name }}!');

        Assert::same($this->render('hello', ['name' => 'World']), 'Hello, World!');
    }

    public function acceptsEverySpellingOfViewName(): void
    {
        $this->project->view('pages/home.twig', 'home');

        foreach (['pages/home', 'pages/home.twig', 'default:pages/home', '@default/pages/home'] as $name) {
            Assert::same($this->render($name), 'home', $name);
        }
    }

    public function rendersViewFromRegisteredNamespace(): void
    {
        $this->project
            ->view('hello.twig', 'default')
            ->view('../modules/blog/hello.twig', 'blog');

        $this->container()->get(ViewsBootloader::class)->addDirectory('blog', $this->project->path('app/modules/blog'));

        Assert::same($this->render('blog:hello'), 'blog');
        Assert::same($this->render('@blog/hello'), 'blog');
        Assert::same($this->render('hello'), 'default');
    }

    public function escapesHtmlByDefault(): void
    {
        $this->project->view('page.twig', '<p>{{ text }}</p><p>{{ text|raw }}</p>');

        Assert::same(
            $this->render('page', ['text' => '<b>"x" & y</b>']),
            '<p>&lt;b&gt;&quot;x&quot; &amp; y&lt;/b&gt;</p><p><b>"x" & y</b></p>',
        );
    }

    public function passesGlobalVariablesFromViewsConfig(): void
    {
        $this->project
            ->config('views', "return ['globalVariables' => ['site' => 'Spiral']];")
            ->view('title.twig', '{{ site }}: {{ page }}');

        Assert::same($this->render('title', ['page' => 'Home']), 'Spiral: Home');
        Assert::same($this->render('title', ['site' => 'Local', 'page' => 'Home']), 'Local: Home');
    }

    public function coexistsWithNativePhpEngine(): void
    {
        $this->project
            ->view('native.php', '<?= "php:" . $name ?>')
            ->view('twig.twig', 'twig:{{ name }}');

        Assert::same($this->render('native', ['name' => 'a']), 'php:a');
        Assert::same($this->render('twig', ['name' => 'b']), 'twig:b');
    }

    public function rendersSingleBlockOfView(): void
    {
        $this->project->view(
            'card.twig',
            '<div>{% block title %}{{ title }}{% endblock %}|{% block body %}body{% endblock %}</div>',
        );

        $view = $this->views()->get('card');

        Assert::same($view->renderBlock('title', ['title' => 'Title']), 'Title');
        Assert::same($view->render(['title' => 'T']), '<div>T|body</div>');
    }

    public function listsTwigViewsThroughEngineLoader(): void
    {
        $this->project
            ->view('a.twig', 'a')
            ->view('nested/b.twig', 'b')
            ->view('c.php', 'c');

        $twig = null;
        foreach ($this->views()->getEngines() as $engine) {
            if ($engine->getLoader()->getExtension() === 'twig') {
                $twig = $engine;
            }
        }

        $list = $twig->getLoader()->list();
        \sort($list);
        Assert::same($list, ['default:a', 'default:nested/b']);
    }
}
