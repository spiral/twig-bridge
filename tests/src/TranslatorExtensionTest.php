<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests;

use Spiral\Translator\TranslatorInterface;
use Spiral\Twig\Bootloader\TwigBootloader;
use Spiral\Twig\Extension\TranslatorExtension;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;
use Spiral\Views\ViewContext;

class TranslatorExtensionTest extends BaseTest
{
    public function defineBootloaders(): array
    {
        return [
            \Spiral\Boot\Bootloader\ConfigurationBootloader::class,
            \Spiral\Bootloader\I18nBootloader::class,
            \Spiral\Twig\Bootloader\TwigBootloader::class,
        ];
    }

    protected function setUp(): void
    {
        // I18nBootloader caches the list of locale directories here; a stale list hides new fixtures.
        @\unlink($this->rootDirectory() . '/runtime/cache/i18n.locales.php');

        parent::setUp();
    }

    public function testMissingTranslationFallsBackToSource(): void
    {
        $this->assertSame(
            'Hello World|Bye World|en',
            $this->render(
                "{{ trans('Hello {name}', {name: n}) }}|{{ 'Bye {name}'|trans({name: n}) }}|{{ locale() }}",
                ['n' => 'World'],
            ),
        );
    }

    public function testTranslatesWithActiveLocale(): void
    {
        $this->getContainer()->get(TranslatorInterface::class)->setLocale('ru');

        $this->assertSame(
            'Привет, Мир|Привет, Мир|ru',
            $this->render(
                "{{ trans('Hello {name}', {name: n}) }}|{{ 'Hello {name}'|trans({name: n}) }}|{{ locale() }}",
                ['n' => 'Мир'],
            ),
        );
    }

    public function testDomainAndLocaleArguments(): void
    {
        $this->assertSame(
            'Здравствуйте, Мир|Привет, Мир',
            $this->render(
                "{{ 'Hello {name}'|trans({name: n}, 'custom', 'ru') }}|{{ trans('Hello {name}', {name: n}, null, 'ru') }}",
                ['n' => 'Мир'],
            ),
        );
    }

    public function testNullAndStringableIds(): void
    {
        $stringable = new class () implements \Stringable {
            public function __toString(): string
            {
                return 'Hello {name}';
            }
        };

        $this->assertSame(
            '|Hello World|Hello {name}',
            $this->render("{{ nothing|trans }}|{{ obj|trans({name: 'World'}) }}|{{ obj|trans(nothing) }}", [
                'nothing' => null,
                'obj' => $stringable,
            ]),
        );
    }

    public function testExplicitRegistrationIsNotDuplicated(): void
    {
        $this->getContainer()->get(TwigBootloader::class)->addExtension(TranslatorExtension::class);

        $this->assertSame('Hello', $this->render("{{ 'Hello'|trans }}"));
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

        $this->assertSame('app', $this->render('{{ locale() }}'));
    }

    private function render(string $template, array $data = []): string
    {
        return $this->getTwig()
            ->getEnvironment(new ViewContext())
            ->createTemplate($template)
            ->render($data);
    }
}
