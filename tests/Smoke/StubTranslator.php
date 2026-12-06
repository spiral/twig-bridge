<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests\Smoke;

use Spiral\Translator\CatalogueManagerInterface;
use Spiral\Translator\TranslatorInterface;

/**
 * Bound by the smoke script the way an application without spiral/framework binds its own translator.
 */
final class StubTranslator implements TranslatorInterface
{
    /**
     * Upper-cases the message, fills `{name}` placeholders and appends the explicit domain and locale, so the smoke
     * output shows every argument the extension passes on.
     */
    public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
    {
        $message = \strtoupper($id);
        foreach ($parameters as $name => $value) {
            $message = \str_replace('{' . \strtoupper((string) $name) . '}', (string) $value, $message);
        }

        return $message . ($domain !== null ? "@{$domain}" : '') . ($locale !== null ? ":{$locale}" : '');
    }

    public function getLocale(): string
    {
        return 'xy';
    }

    public function getDomain(string $bundle): string
    {
        return 'messages';
    }

    public function getCatalogueManager(): CatalogueManagerInterface
    {
        throw new \LogicException('Not used by the bridge.');
    }
}
