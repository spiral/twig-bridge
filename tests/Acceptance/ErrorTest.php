<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests\Acceptance;

use Spiral\Twig\Exception\SyntaxException;
use Spiral\Twig\Tests\Acceptance\Fixture\Bomb;
use Spiral\Views\Exception\RenderException;
use Spiral\Views\Exception\ViewException;
use Testo\Assert;
use Testo\Test;
use Twig\Error\LoaderError;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;

/**
 * What the application sees when a view cannot be rendered. Locations are looked up along the exception
 * chain, so wrapping an error does not break the scenario as long as the original stays reachable.
 */
#[Test]
final class ErrorTest extends AcceptanceCase
{
    public function reportsMissingView(): void
    {
        $this->project->view('exists.twig', 'x');

        $e = $this->catch(fn() => $this->render('missing'));

        Assert::instanceOf($e, ViewException::class);
        Assert::string($e->getMessage())->contains('missing');
    }

    public function reportsSyntaxErrorAsCompileErrorWithLocation(): void
    {
        $this->project->view('broken.twig', "line 1\nline 2\n{{ unclosed\n");

        $e = $this->catch(fn() => $this->render('broken'));

        Assert::instanceOf($e, SyntaxException::class);
        Assert::instanceOf($e, ViewException::class);
        Assert::same(\realpath($e->getFile()), \realpath($this->project->path('app/views/broken.twig')));
        Assert::same($e->getLine(), 3);
    }

    public function reportsUnknownFilterAsSyntaxError(): void
    {
        $this->project->view('page.twig', '{{ x|no_such_filter }}');

        $e = $this->catch(fn() => $this->render('page'));

        Assert::instanceOf($e, SyntaxException::class);
        Assert::string($e->getMessage())->contains('no_such_filter');
    }

    public function locatesSyntaxErrorInIncludedTemplate(): void
    {
        $this->project
            ->view('partial.twig', "ok\n{% if %}")
            ->view('page.twig', '{% include "partial" %}');

        $e = $this->catch(fn() => $this->render('page'));

        $this->assertChainPointsTo($e, 'partial.twig', 2);
    }

    public function locatesSyntaxErrorInLayout(): void
    {
        $this->project
            ->view('layout.twig', "ok\n{% if %}")
            ->view('page.twig', '{% extends "layout" %}');

        $e = $this->catch(fn() => $this->render('page'));

        $this->assertChainPointsTo($e, 'layout.twig', 2);
    }

    public function reportsMissingIncludedTemplate(): void
    {
        $this->project->view('page.twig', '{% include "missing_partial" %}');

        $e = $this->catch(fn() => $this->render('page'));

        Assert::string($e->getMessage())->contains('missing_partial');
        $this->assertChainPointsTo($e, 'page.twig', 1);
    }

    public function reportsMissingLayout(): void
    {
        $this->project->view('page.twig', '{% extends "missing_layout" %}');

        $e = $this->catch(fn() => $this->render('page'));

        Assert::string($e->getMessage())->contains('missing_layout');
    }

    public function keepsExceptionThrownByTemplateCode(): void
    {
        $this->project->view('page.twig', "ok\n{{ bomb.explode() }}");

        $e = $this->catch(fn() => $this->render('page', ['bomb' => new Bomb()]));

        Assert::instanceOf($this->findInChain($e, static fn(\Throwable $i): bool => $i instanceof \DomainException), \DomainException::class);
        $this->assertChainPointsTo($e, 'page.twig', 2);
    }

    public function refusesViewsOutsideConfiguredDirectories(): void
    {
        $this->project
            ->view('../secret.twig', 'secret')
            ->view('page.twig', '{% include "../secret" %}');

        Assert::instanceOf($this->catch(fn() => $this->render('../secret')), ViewException::class);
        Assert::string($this->catch(fn() => $this->render('page'))->getMessage())->contains('outside');
    }

    public function wrapsRenderTimeErrorsIntoViewException(): void
    {
        $this->project
            ->view('partial.twig', '{% if %}')
            ->view('syntax.twig', '{% include "partial" %}')
            ->view('missing.twig', '{% include "missing_partial" %}')
            ->view('runtime.twig', '{{ bomb.explode() }}');

        $syntax = $this->catch(fn() => $this->render('syntax'));
        Assert::instanceOf($syntax, RenderException::class);
        Assert::instanceOf($syntax->getPrevious(), SyntaxError::class);
        Assert::same(\realpath($syntax->getFile()), \realpath($this->project->path('app/views/partial.twig')));
        Assert::same($syntax->getLine(), 1);

        $missing = $this->catch(fn() => $this->render('missing'));
        Assert::instanceOf($missing, RenderException::class);
        Assert::instanceOf($missing->getPrevious(), LoaderError::class);
        Assert::same(\realpath($missing->getFile()), \realpath($this->project->path('app/views/missing.twig')));

        $runtime = $this->catch(fn() => $this->render('runtime', ['bomb' => new Bomb()]));
        Assert::instanceOf($runtime, RenderException::class);
        Assert::instanceOf($runtime->getPrevious(), RuntimeError::class);
        Assert::instanceOf($runtime->getPrevious()?->getPrevious(), \DomainException::class);
        Assert::same(\realpath($runtime->getFile()), \realpath($this->project->path('app/views/runtime.twig')));
    }

    private function assertChainPointsTo(\Throwable $e, string $view, int $line): void
    {
        $file = \realpath($this->project->path('app/views/' . $view));
        $found = $this->findInChain(
            $e,
            static fn(\Throwable $i): bool => \realpath($i->getFile()) === $file && $i->getLine() === $line,
        );

        Assert::notNull($found, \sprintf('No exception in the chain points to %s:%d.', $view, $line));
    }

    private function findInChain(\Throwable $e, \Closure $match): ?\Throwable
    {
        for ($i = $e; $i !== null; $i = $i->getPrevious()) {
            if ($match($i)) {
                return $i;
            }
        }

        return null;
    }

    private function catch(\Closure $action): \Throwable
    {
        try {
            $action();
        } catch (\Throwable $e) {
            return $e;
        }

        Assert::fail('An exception was expected.');
    }
}
