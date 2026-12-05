<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests;

use Testo\Test;
use Testo\Assert;
use Spiral\Twig\Extension\TranslatorExtension;
use Spiral\Views\ViewContext;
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
        $twig = $this->getTwig();
        $env = $this->getTwig()->getEnvironment(new ViewContext());
        $extension = $env->getExtension(CoreExtension::class);
        $extension->setTimezone('Europe/Paris');

        Assert::same($twig->get('extensions:timezone', new ViewContext())
            ->render(['test_date' => new \DateTime('2021-06-01 00:00', new \DateTimeZone('UTC'))]), '02:00 CEST');
    }

    public function testTranslatorExtensionSkippedWithoutTranslator(): void
    {
        Assert::false($this->getTwig()->getEnvironment(new ViewContext())->hasExtension(TranslatorExtension::class));
    }

    public function testCustomExtension(): void
    {
        $twig = $this->getTwig();
        $env = $twig->getEnvironment(new ViewContext());
        $env->addExtension(new PrefixExtension());

        Assert::same($twig->get('extensions:prefix', new ViewContext())->render(['test_word' => 'hello']), 'hellotest_prefix');
    }
}
