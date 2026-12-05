<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests\Acceptance;

use Spiral\Bootloader\I18nBootloader;
use Spiral\Core\Container\Autowire;
use Spiral\Translator\TranslatorInterface;
use Spiral\Twig\Bootloader\TwigBootloader;
use Spiral\Twig\Exception\ConfigException;
use Spiral\Twig\Exception\SyntaxException;
use Spiral\Twig\Extension\ContainerExtension;
use Spiral\Twig\Tests\Acceptance\Fixture\Clock;
use Spiral\Twig\Tests\Acceptance\Fixture\GreetingExtension;
use Spiral\Views\Exception\RenderException;
use Testo\Assert;
use Testo\Expect;
use Testo\Test;
use Twig\Error\RuntimeError;

/**
 * Twig extensions and environment options configured through the application.
 */
#[Test]
final class ExtensionTest extends AcceptanceCase
{
    public function resolvesContainerServicesInTemplates(): void
    {
        $this->project->view('clock.twig', '{{ get(service).now }}');
        $this->container()->bindSingleton(Clock::class, new Clock('09:30'));

        Assert::same($this->render('clock', ['service' => Clock::class]), '09:30');
    }

    public function registersExtensionFromConfigFile(): void
    {
        $this->project
            ->config('views/twig', \sprintf(
                "return ['extensions' => [%s::class, new %s(%s::class, ['greeting' => 'Hi'])]];",
                ContainerExtension::class,
                Autowire::class,
                GreetingExtension::class,
            ))
            ->view('page.twig', '{{ "Anton"|greet }} at {{ get(clock).now }}');

        Assert::same($this->render('page', ['clock' => Clock::class]), 'Hi, Anton at 12:00');
    }

    public function configFileReplacesDefaultExtensions(): void
    {
        $this->project
            ->config('views/twig', \sprintf("return ['extensions' => [%s::class]];", GreetingExtension::class))
            ->view('page.twig', '{{ get("x") }}');

        Expect::exception(SyntaxException::class)->withMessageContaining('get');

        $this->render('page');
    }

    public function registersExtensionThroughBootloader(): void
    {
        $this->project->view('page.twig', '{{ greeting() }}: {{ "Anton"|greet }} at {{ get(clock).now }}');
        $this->container()->get(TwigBootloader::class)->addExtension(new GreetingExtension('Hey'));

        Assert::same($this->render('page', ['clock' => Clock::class]), 'Hey: Hey, Anton at 12:00');
    }

    public function exposesTranslatorWhenApplicationHasOne(): void
    {
        $this->project
            ->withBootloaders(I18nBootloader::class)
            ->config('translator', "return ['locale' => 'en', 'autoRegister' => false];")
            ->locale('ru', 'messages', ['Hello, {name}' => 'Привет, {name}'])
            ->view('hello.twig', "{{ 'Hello, {name}'|trans({name: name}) }} ({{ locale() }})");

        Assert::same($this->render('hello', ['name' => 'Anton']), 'Hello, Anton (en)');

        $this->container()->get(TranslatorInterface::class)->setLocale('ru');
        Assert::same($this->render('hello', ['name' => 'Антон']), 'Привет, Антон (ru)');
    }

    public function hasNoTranslatorFunctionsWithoutTranslator(): void
    {
        $this->project->view('hello.twig', "{{ 'Hello'|trans }}");

        Expect::exception(SyntaxException::class)->withMessageContaining('trans');

        $this->render('hello');
    }

    public function appliesEnvironmentOptionsFromConfigFile(): void
    {
        $this->project
            ->config('views/twig', "return ['options' => ['strict_variables' => true]];")
            ->view('page.twig', '{{ missing }}');

        Expect::exception(RenderException::class)
            ->withMessageContaining('missing')
            ->withPrevious(RuntimeError::class);

        $this->render('page');
    }

    public function rendersUndefinedVariablesAsEmptyByDefault(): void
    {
        $this->project->view('page.twig', '[{{ missing }}]');

        Assert::same($this->render('page'), '[]');
    }

    public function appliesEnvironmentOptionsFromBootloader(): void
    {
        $this->project->view('page.twig', '{{ html }}');
        $this->container()->get(TwigBootloader::class)->setOption('autoescape', false);

        Assert::same($this->render('page', ['html' => '<b>x</b>']), '<b>x</b>');
    }

    public function rejectsInvalidExtensionReference(): void
    {
        $this->project
            ->config('views/twig', "return ['extensions' => [42]];")
            ->view('page.twig', 'x');

        $e = null;
        try {
            $this->render('page');
        } catch (\Throwable $e) {
        }

        // The container wraps whatever the engine factory throws; the cause has to stay in the chain.
        Assert::notNull($e, 'An exception was expected.');
        $chain = [];
        for ($i = $e; $i !== null; $i = $i->getPrevious()) {
            $chain[] = $i::class;
        }
        Assert::contains($chain, ConfigException::class);
    }
}
