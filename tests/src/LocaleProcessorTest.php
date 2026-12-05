<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests;

use Spiral\Translator\Views\LocaleDependency;
use Spiral\Views\Context\ValueDependency;
use Spiral\Views\ViewContext;
use Testo\Assert;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

#[Test]
final class LocaleProcessorTest extends BaseTest
{
    public function defineBootloaders(): array
    {
        return [
            \Spiral\Boot\Bootloader\ConfigurationBootloader::class,
            \Spiral\Bootloader\Views\TranslatedCacheBootloader::class,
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

    public function testTranslatesBracketedText(): void
    {
        $context = (new ViewContext())->withDependency(new ValueDependency(LocaleDependency::NAME, 'ru'));

        Assert::same($this->getTwig()->get('other:locale', $context)->render([]), 'Привет, {name}');
    }
}
