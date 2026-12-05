<?php

declare(strict_types=1);

namespace Spiral\Twig\Config;

use Spiral\Core\Container\Autowire;
use Spiral\Core\InjectableConfig;
use Spiral\Twig\Exception\ConfigException;

final class TwigConfig extends InjectableConfig
{
    public const CONFIG = 'views/twig';

    protected array $config = [
        'options' => [],
        'extensions' => [],
        'processors' => [],
    ];

    /**
     * Twig environment options; `autoescape` defaults to `'name'`, picking the escaper by template extension.
     */
    public function getOptions(): array
    {
        // Not in the bootloader defaults: a config file with its own `options` replaces that array as a whole.
        return $this->config['options'] + ['autoescape' => 'name'];
    }

    /**
     * @return Autowire[]
     */
    public function getExtensions(): array
    {
        $extensions = [];
        foreach ($this->config['extensions'] as $extension) {
            if (is_object($extension) && !$extension instanceof Autowire) {
                $extensions[] = $extension;
                continue;
            }

            $extensions[] = $this->wire($extension);
        }

        return $extensions;
    }

    /**
     * @return Autowire[]
     */
    public function getProcessors(): array
    {
        $processors = [];
        foreach ($this->config['processors'] as $processor) {
            if (is_object($processor) && !$processor instanceof Autowire) {
                $processors[] = $processor;
                continue;
            }

            $processors[] = $this->wire($processor);
        }

        return $processors;
    }

    /**
     * @throws ConfigException
     */
    private function wire(mixed $item): Autowire
    {
        if ($item instanceof Autowire) {
            return $item;
        }

        if (is_string($item)) {
            return new Autowire($item);
        }

        throw new ConfigException('Invalid class reference in view config.');
    }
}
