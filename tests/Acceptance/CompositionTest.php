<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests\Acceptance;

use Spiral\Views\Bootloader\ViewsBootloader;
use Testo\Assert;
use Testo\Test;

/**
 * Templates referring to other templates by Spiral view names.
 */
#[Test]
final class CompositionTest extends AcceptanceCase
{
    public function extendsLayoutAndOverridesBlocks(): void
    {
        $this->project
            ->view('layouts/base.twig', '<title>{% block title %}Site{% endblock %}</title>{% block body %}{% endblock %}')
            ->view('page.twig', '{% extends "layouts/base" %}{% block title %}{{ parent() }} - Page{% endblock %}{% block body %}{{ text }}{% endblock %}');

        Assert::same($this->render('page', ['text' => 'content']), '<title>Site - Page</title>content');
    }

    public function extendsLayoutFromAnotherNamespace(): void
    {
        $this->project
            ->view('../layouts/main.twig', '[{% block body %}{% endblock %}]')
            ->view('a.twig', '{% extends "layouts:main" %}{% block body %}a{% endblock %}')
            ->view('b.twig', '{% extends "@layouts/main" %}{% block body %}b{% endblock %}');
        $this->container()->get(ViewsBootloader::class)->addDirectory('layouts', $this->project->path('app/layouts'));

        Assert::same($this->render('a'), '[a]');
        Assert::same($this->render('b'), '[b]');
    }

    public function includesPartialsWithVariables(): void
    {
        $this->project
            ->view('partials/item.twig', '<li>{{ item }}</li>')
            ->view('list.twig', '{% for i in items %}{% include "partials/item" with {item: i} only %}{% endfor %}')
            ->view('fn.twig', '{{ include("partials/item", {item: "fn"}) }}');

        Assert::same($this->render('list', ['items' => ['a', 'b']]), '<li>a</li><li>b</li>');
        Assert::same($this->render('fn'), '<li>fn</li>');
    }

    public function importsMacros(): void
    {
        $this->project
            ->view('macros/forms.twig', '{% macro input(name) %}<input name="{{ name }}">{% endmacro %}')
            ->view('form.twig', '{% import "macros/forms" as forms %}{{ forms.input("email") }}')
            ->view('form-from.twig', '{% from "macros/forms" import input %}{{ input("login") }}');

        Assert::same($this->render('form'), '<input name="email">');
        Assert::same($this->render('form-from'), '<input name="login">');
    }

    public function embedsTemplateWithOverriddenBlocks(): void
    {
        $this->project
            ->view('box.twig', '<div>{% block content %}empty{% endblock %}</div>')
            ->view('page.twig', '{% embed "box" %}{% block content %}full{% endblock %}{% endembed %}');

        Assert::same($this->render('page'), '<div>full</div>');
    }

    public function insertsRawSourceOfAnotherTemplate(): void
    {
        $this->project
            ->view('snippet.twig', '{{ not_rendered }}')
            ->view('page.twig', '{{ source("snippet") }}');

        Assert::same($this->render('page'), '{{ not_rendered }}');
    }

    public function checksTemplateExistence(): void
    {
        $this->project
            ->view('exists.twig', 'x')
            ->view('page.twig', '{{ include(["missing", "exists"]) }}');

        Assert::same($this->render('page'), 'x');
    }

    public function ignoresMissingIncludeWhenAsked(): void
    {
        $this->project->view(
            'page.twig',
            'a{% include "missing" ignore missing %}{{ include("missing", ignore_missing = true) }}{{ source("missing", ignore_missing = true) }}b',
        );

        Assert::same($this->render('page'), 'ab');
    }

    public function loadsTemplatesWithDotsInName(): void
    {
        $this->project
            ->view('base.html.twig', '[{% block body %}{% endblock %}]')
            ->view('page.html.twig', '{% extends "base.html.twig" %}{% block body %}page{% endblock %}');

        Assert::same($this->render('page.html.twig'), '[page]');
    }
}
