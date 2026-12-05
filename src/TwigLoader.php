<?php

declare(strict_types=1);

namespace Spiral\Twig;

use Spiral\Views\ContextInterface;
use Spiral\Views\Exception\EngineException;
use Spiral\Views\Exception\LoaderException;
use Spiral\Views\LoaderInterface;
use Spiral\Views\ProcessorInterface;
use Spiral\Views\Traits\ProcessorTrait;
use Spiral\Views\ViewSource;
use Twig\Error\LoaderError;
use Twig\Loader\LoaderInterface as TwigLoaderInterface;
use Twig\Source;

final class TwigLoader implements TwigLoaderInterface
{
    use ProcessorTrait;

    private ?ContextInterface $context = null;

    /**
     * @param array<ProcessorInterface> $processors
     */
    public function __construct(
        private readonly LoaderInterface $loader,
        array $processors,
    ) {
        $this->processors = $processors;
    }

    /**
     * Lock loader to specific context.
     */
    public function setContext(ContextInterface $context): void
    {
        $this->context = $context;
    }

    #[\Override]
    public function getSourceContext(string $name): Source
    {
        if ($this->context === null) {
            throw new EngineException('Unable to use TwigLoader without given context.');
        }

        // Apply processors
        $source = $this->process($this->load($name), $this->context);

        return new Source(
            $source->getCode(),
            \sprintf('%s:%s.%s', $source->getNamespace(), $source->getName(), (string) $this->loader->getExtension()),
            $source->getFilename(),
        );
    }

    #[\Override]
    public function getCacheKey(string $name): string
    {
        if ($this->context === null) {
            throw new EngineException('Unable to use TwigLoader without given context.');
        }

        $filename = $this->load($name)->getFilename();

        return \sprintf('%s.%s', $filename, $this->context->getID());
    }

    #[\Override]
    public function isFresh(string $name, int $time): bool
    {
        return \filemtime($this->load($name)->getFilename()) < $time;
    }

    #[\Override]
    public function exists(string $name): bool
    {
        return $this->loader->exists($name);
    }

    /**
     * Twig recognizes a missing template only by its own LoaderError, e.g. for `ignore missing`.
     *
     * @throws LoaderError
     */
    private function load(string $name): ViewSource
    {
        try {
            return $this->loader->load($name);
        } catch (LoaderException $e) {
            throw new LoaderError($e->getMessage(), previous: $e);
        }
    }
}
