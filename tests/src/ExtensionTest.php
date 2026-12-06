<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests;

use Spiral\Twig\Bootloader\TwigBootloader;
use Spiral\Twig\Extension\TranslatorExtension;
use Spiral\Views\Context\ValueDependency;
use Spiral\Views\ViewContext;
use Testo\Assert;
use Testo\Test;
use Twig\Environment;
use Twig\Extension\CoreExtension;

#[Test]
final class ExtensionTest extends BaseTest
{
    protected string $x;

    public function getX(): string
    {
        return $this->x;
    }

    public function testContainer(): void
    {
        $this->getContainer()->bind('test', $this);

        $this->x = 'XXX';
        Assert::same($this->getTwig()->get('get', new ViewContext())->render([]), 'Get from: XXX');

        $this->x = 'YYY';
        Assert::same($this->getTwig()->get('get', new ViewContext())->render([]), 'Get from: YYY');
    }

    public function testGlobalExtension(): void
    {
        $this->getContainer()->get(TwigBootloader::class)->addConfigurator(
            static fn(Environment $twig) => $twig->getExtension(CoreExtension::class)->setTimezone('Europe/Paris'),
        );
        $twig = $this->getTwig();
        $date = new \DateTime('2021-06-01 00:00', new \DateTimeZone('UTC'));

        foreach (self::contexts() as $context) {
            Assert::same($twig->get('extensions:timezone', $context)->render(['test_date' => $date]), '02:00 CEST');
        }
    }

    public function testTranslatorExtensionSkippedWithoutTranslator(): void
    {
        Assert::false($this->getTwig()->getEnvironment(new ViewContext())->hasExtension(TranslatorExtension::class));
    }

    public function testCustomExtension(): void
    {
        $this->getContainer()->get(TwigBootloader::class)->addConfigurator(
            static fn(Environment $twig) => $twig->addExtension(new PrefixExtension()),
        );
        $twig = $this->getTwig();

        foreach (self::contexts() as $context) {
            Assert::same($twig->get('extensions:prefix', $context)->render(['test_word' => 'hello']), 'hellotest_prefix');
        }
    }

    /**
     * @return list<ViewContext> Contexts that get environments of their own.
     */
    private static function contexts(): array
    {
        return [
            new ViewContext(),
            (new ViewContext())->withDependency(new ValueDependency('theme', 'light')),
            (new ViewContext())->withDependency(new ValueDependency('theme', 'dark')),
        ];
    }
}
