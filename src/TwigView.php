<?php

declare(strict_types=1);

namespace Spiral\Twig;

use Spiral\Views\Exception\RenderException;
use Spiral\Views\ViewInterface;
use Twig\TemplateWrapper;

final class TwigView implements ViewInterface
{
    public function __construct(
        private readonly TemplateWrapper $wrapper,
    ) {}

    #[\Override]
    public function render(array $data = []): string
    {
        try {
            return $this->wrapper->render($data);
        } catch (\Throwable $e) {
            throw new RenderException($e);
        }
    }

    /**
     * @throws RenderException Wraps any error raised while rendering, the original one is kept as previous.
     */
    public function renderBlock(string $name, array $context = []): string
    {
        try {
            return $this->wrapper->renderBlock($name, $context);
        } catch (\Throwable $e) {
            throw new RenderException($e);
        }
    }
}
