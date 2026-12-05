<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests;

use Testo\Test;
use Testo\Lifecycle\BeforeTest;
use Testo\Assert;
use Spiral\Translator\TranslatorInterface;
use Spiral\Twig\Bootloader\TwigBootloader;
use Spiral\Twig\Extension\TranslatorExtension;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;
use Spiral\Views\ViewContext;

#[Test]
final class TranslatorExtensionTest extends BaseTest
{
    public function defineBootloaders(): array
    {
        return [
            \Spiral\Boot\Bootloader\ConfigurationBootloader::class,
            \Spiral\Bootloader\I18nBootloader::class,
            \Spiral\Twig\Bootloader\TwigBootloader::class,
        ];
    }

    #[BeforeTest]
    protected function setUp(): void
    {
        // I18nBootloader caches the list of locale directories here; a stale list hides new fixtures.
        @\unlink($this->rootDirectory() . '/runtime/cache/i18n.locales.php');

        parent::setUp();
    }

    public function testMissingTranslationFallsBackToSource(): void
    {
        Assert::same($this->render(
            "{{ trans('Hello {name}', {name: n}) }}|{{ 'Bye {name}'|trans({name: n}) }}|{{ locale() }}",
            ['n' => 'World'],
        ), 'Hello World|Bye World|en');
    }

    public function testTranslatesWithActiveLocale(): void
    {
        $this->getContainer()->get(TranslatorInterface::class)->setLocale('ru');

        Assert::same($this->render(
            "{{ trans('Hello {name}', {name: n}) }}|{{ 'Hello {name}'|trans({name: n}) }}|{{ locale() }}",
            ['n' => 'Мир'],
        ), 'Привет, Мир|Привет, Мир|ru');
    }

    public function testDomainAndLocaleArguments(): void
    {
        Assert::same($this->render(
            "{{ 'Hello {name}'|trans({name: n}, 'custom', 'ru') }}|{{ trans('Hello {name}', {name: n}, null, 'ru') }}",
            ['n' => 'Мир'],
        ), 'Здравствуйте, Мир|Привет, Мир');
    }

    public function testNullAndStringableIds(): void
    {
        $stringable = new class () implements \Stringable {
            public function __toString(): string
            {
                return 'Hello {name}';
            }
        };

        Assert::same($this->render("{{ nothing|trans }}|{{ obj|trans({name: 'World'}) }}|{{ obj|trans(nothing) }}", [
            'nothing' => null,
            'obj' => $stringable,
        ]), '|Hello World|Hello {name}');
    }

    public function testExplicitRegistrationIsNotDuplicated(): void
    {
        $this->getContainer()->get(TwigBootloader::class)->addExtension(TranslatorExtension::class);

        Assert::same($this->render("{{ 'Hello'|trans }}"), 'Hello');
    }

    public function testAppExtensionWinsNameClash(): void
    {
        $this->getContainer()->get(TwigBootloader::class)->addExtension(
            new class () extends AbstractExtension {
                public function getFunctions(): array
                {
                    return [new TwigFunction('locale', static fn (): string => 'app')];
                }
            }
        );

        Assert::same($this->render('{{ locale() }}'), 'app');
    }

    private function render(string $template, array $data = []): string
    {
        return $this->getTwig()
            ->getEnvironment(new ViewContext())
            ->createTemplate($template)
            ->render($data);
    }
}
