<?php

declare(strict_types=1);

namespace Spiral\Twig\Config;

use Spiral\Core\Container\Autowire;
use Spiral\Core\InjectableConfig;
use Spiral\Twig\EnvironmentConfiguratorInterface;
use Spiral\Twig\Exception\ConfigException;

final class TwigConfig extends InjectableConfig
{
    public const CONFIG = 'views/twig';

    protected array $config = [
        'options' => [],
        'extensions' => [],
        'processors' => [],
        'configurators' => [],
    ];

    /**
     * Twig environment options; `autoescape` defaults to `'name'`, picking the escaper by template extension.
     *
     * @throws ConfigException
     */
    public function getOptions(): array
    {
        // Not in the bootloader defaults: a config file with its own `options` replaces that array as a whole.
        return $this->section('options') + ['autoescape' => 'name'];
    }

    /**
     * @return list<Autowire|object> Configured objects are returned as is, class names are wrapped in Autowire.
     * @throws ConfigException
     */
    public function getExtensions(): array
    {
        return $this->wireAll($this->section('extensions'));
    }

    /**
     * @return list<Autowire|object> Configured objects are returned as is, class names are wrapped in Autowire.
     * @throws ConfigException
     */
    public function getProcessors(): array
    {
        return $this->wireAll($this->section('processors'));
    }

    /**
     * @return list<Autowire|object> Configured objects, closures included, are returned as is, class names are
     *         wrapped in Autowire.
     * @throws ConfigException When a string is not the name of an `EnvironmentConfiguratorInterface` class.
     */
    public function getConfigurators(): array
    {
        $configurators = $this->section('configurators');
        /** @var mixed $configurator */
        foreach ($configurators as $configurator) {
            if (\is_string($configurator) && !\is_subclass_of($configurator, EnvironmentConfiguratorInterface::class)) {
                throw new ConfigException(\sprintf(
                    'The Twig configurator `%s` is not a class implementing %s.',
                    $configurator,
                    EnvironmentConfiguratorInterface::class,
                ));
            }
        }

        return $this->wireAll($configurators);
    }

    /**
     * @throws ConfigException
     */
    private function section(string $key): array
    {
        /** @var mixed $value */
        $value = $this->config[$key] ?? [];

        return \is_array($value) ? $value : throw new ConfigException(\sprintf('The `%s` view config entry must be an array.', $key));
    }

    /**
     * @return list<Autowire|object>
     * @throws ConfigException
     */
    private function wireAll(array $items): array
    {
        $result = [];
        /** @var mixed $item */
        foreach ($items as $item) {
            $result[] = \is_object($item) ? $item : $this->wire($item);
        }

        return $result;
    }

    /**
     * @return Autowire<object>
     * @throws ConfigException
     */
    private function wire(mixed $item): Autowire
    {
        if (\is_string($item) && $item !== '') {
            return new Autowire($item);
        }

        throw new ConfigException('Invalid class reference in view config.');
    }
}
