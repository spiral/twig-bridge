<?php

declare(strict_types=1);

namespace Spiral\Twig\Extension;

use Spiral\Translator\TranslatorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Exposes the Spiral translator to templates: `trans` function and filter, `locale()` function.
 */
final class TranslatorExtension extends AbstractExtension
{
    public function __construct(
        private readonly TranslatorInterface $translator
    ) {
    }

    #[\Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('trans', $this->trans(...)),
            new TwigFunction('locale', $this->locale(...)),
        ];
    }

    #[\Override]
    public function getFilters(): array
    {
        return [
            new TwigFilter('trans', $this->trans(...)),
        ];
    }

    /**
     * @param array<array-key, mixed>|null $parameters values for `{name}` placeholders
     */
    public function trans(
        string|\Stringable|null $id,
        ?array $parameters = [],
        ?string $domain = null,
        ?string $locale = null
    ): string {
        $id = (string) $id;
        if ($id === '') {
            return '';
        }

        return $this->translator->trans($id, $parameters ?? [], $domain, $locale);
    }

    public function locale(): string
    {
        return $this->translator->getLocale();
    }
}
