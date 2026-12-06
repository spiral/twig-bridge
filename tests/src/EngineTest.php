<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests;

use Spiral\Twig\Exception\SyntaxException;
use Spiral\Twig\TwigEngine;
use Spiral\Views\Context\ValueDependency;
use Spiral\Views\Exception\RenderException;
use Spiral\Views\ViewContext;
use Spiral\Views\ViewLoader;
use Testo\Assert;
use Testo\Expect;
use Testo\Test;
use Twig\Error\LoaderError;
use Twig\Error\RuntimeError;

#[Test]
final class EngineTest extends BaseTest
{
    public function testList(): void
    {
        $views = $this->getTwig()
            ->getLoader()
            ->list();

        Assert::contains($views, 'default:test');
        Assert::contains($views, 'other:test');
    }

    public function testRender(): void
    {
        $twig = $this->getTwig();
        Assert::same($twig->get('test', new ViewContext())
            ->render([]), 'test');

        Assert::same($twig->get('other:test', new ViewContext())
            ->render([]), 'other test');
    }

    public function testRenderInContext(): void
    {
        $ctx = new ViewContext();
        $ctx = $ctx->withDependency(new ValueDependency('name', 'Test'));

        $twig = $this->getTwig();
        Assert::same($twig->get('other:ctx', $ctx)
            ->render(['name' => 'Anton']), 'hello Anton of Test');
    }

    public function testRenderBlockException(): void
    {
        Expect::exception(RenderException::class)->withPrevious(RuntimeError::class);

        $ctx = new ViewContext();

        $twig = $this->getTwig();
        $twig->get('other:block', $ctx)
            ->renderBlock('not_block');
    }

    public function testRenderBlock(): void
    {
        $ctx = new ViewContext();
        $message = 'hello test';
        $twig = $this->getTwig();

        Assert::same($twig->get('other:block', $ctx)
            ->renderBlock('test_block', ['message' => $message]), $message);
    }

    public function testIgnoreMissingSkipsAbsentTemplate(): void
    {
        $twig = $this->getTwig();

        Assert::same($twig->get('other:ignore-missing', new ViewContext())->render([]), '[]');
    }

    public function testMissingIncludeThrowsRenderException(): never
    {
        Expect::exception(RenderException::class)
            ->withMessageContaining('absent')
            ->withPrevious(LoaderError::class);

        $this->getTwig()->get('other:include-missing', new ViewContext())->render([]);
    }

    public function testRenderDottedName(): void
    {
        $twig = $this->getTwig();

        Assert::same($twig->get('dotted.html.twig', new ViewContext())->render(['title' => '<x>']), '<b>&lt;x&gt;</b>');
    }

    public function testNameAutoescapeFollowsTemplateExtension(): void
    {
        $twig = (new TwigEngine(options: ['autoescape' => 'name']))
            ->withLoader(new ViewLoader(['default' => [__DIR__ . '/../app/views/default']]));

        $html = $twig->get('dotted.html.twig', new ViewContext())->render(['title' => '"x"']);
        $js = $twig->get('dotted.js.twig', new ViewContext())->render(['title' => '"x"']);

        Assert::same($html, '<b>&quot;x&quot;</b>');
        Assert::same($js, 'var t = "\u0022x\u0022";');
    }

    public function testSyntaxException(): void
    {
        $twig = $this->getTwig();
        $e = null;
        try {
            $twig->compile('other:error', new ViewContext());
        } catch (SyntaxException $e) {
        }

        Assert::instanceOf($e, SyntaxException::class);
        Assert::string($e->getMessage())->contains('end of template');
        Assert::string($e->getFile())->contains('error.twig');
        Assert::same($e->getLine(), 2);
    }
}
