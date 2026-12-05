# Spiral Framework: Twig Adapter

[![PHP Version Require](https://poser.pugx.org/spiral/twig-bridge/require/php)](https://packagist.org/packages/spiral/twig-bridge)
[![Latest Stable Version](https://poser.pugx.org/spiral/twig-bridge/v/stable)](https://packagist.org/packages/spiral/twig-bridge)
[![testo](https://github.com/spiral/twig-bridge/actions/workflows/testo.yml/badge.svg)](https://github.com/spiral/twig-bridge/actions)
[![psalm](https://github.com/spiral/twig-bridge/actions/workflows/static-analysis.yml/badge.svg)](https://github.com/spiral/twig-bridge/actions)
[![Codecov](https://codecov.io/gh/spiral/twig-bridge/branch/2.x/graph/badge.svg)](https://app.codecov.io/gh/spiral/twig-bridge/tree/2.x)
[![Total Downloads](https://poser.pugx.org/spiral/twig-bridge/downloads)](https://packagist.org/packages/spiral/twig-bridge)
[![type-coverage](https://shepherd.dev/github/spiral/twig-bridge/coverage.svg)](https://shepherd.dev/github/spiral/twig-bridge)
[![psalm-level](https://shepherd.dev/github/spiral/twig-bridge/level.svg)](https://shepherd.dev/github/spiral/twig-bridge)

<b>[Documentation](https://spiral.dev/docs/views-twig)</b> | [Framework Bundle](https://github.com/spiral/framework)

## Installation

The extension requires `spiral/views` package.

```
composer require spiral/twig-bridge
```

To enable extension modify your application by adding `Spiral\Twig\Bootloader\TwigBootloader`:

```php

class App extends Kernel
{
    /*
     * List of components and extensions to be automatically registered
     * within system container on application start.
     */
    protected const LOAD = [
        // ...
        
        Spiral\Twig\Bootloader\TwigBootloader::class,
    ];
}
```

## Configuration

You can enable any custom twig extension by requesting `Spiral\Twig\TwigEngine` in your bootloaders:

```php
class TwigExtensionBootloader extends Bootloader 
{
    public function boot(TwigEngine $engine)
    {
        $engine->addExtension(new Extension());
    }
}
```

## Lazy Configuration

To configure TwigEngine on demand use functionality provided by `TwigBootloader`:

```php
class TwigExtensionBootloader extends Bootloader 
{
    public function boot(TwigBootloader $twig)
    {
        $twig->addExtension('container.binding');
    }
}
```
> **Note**
> Following methods are available `setOption`, `addExtension`, `addProcessor`.

## Translation

When `Spiral\Translator\TranslatorInterface` is bound (e.g. via `I18nBootloader`), templates get
a `trans` function and filter, and a `locale()` function:

```twig
{{ trans('Hello {name}', {name: user.name}) }}
{{ 'Hello {name}'|trans({name: user.name}, 'domain', 'ru') }}
<html lang="{{ locale() }}">
```

Arguments are `parameters`, `domain` and `locale`; all optional. Without a domain the translator's
default one (`messages`) is used, not the per-view `view-*` domain of `[[...]]` blocks. A missing
translation renders the source string with placeholders filled in.

> **Note**
> - `trans()` and `locale()` follow the translator's current locale at render time, while `[[...]]`
>   blocks use the locale of the view context. When rendering with a context for another locale,
>   pass it explicitly: `trans('Hello', {}, null, 'ru')`.
> - The output is escaped. Don't apply `|raw` to a translation that takes untrusted parameters:
>   placeholders are filled in before escaping, so `|raw` leaves them unescaped as well.
> - With `autoRegister` enabled (the default in debug mode) every missing string is saved to the
>   locale catalogue, so translate only static strings, not user content like `comment.body|trans`.
> - `i18n:index` scans PHP code only, so `trans` strings from templates reach the catalogue only
>   through `autoRegister` when the page renders.
> - If your own extension defines `trans` or `locale`, it takes precedence over the bundled one.

## License:

MIT License (MIT). Please see [`LICENSE`](./LICENSE) for more information. Maintained by [Spiral Scout](https://spiralscout.com).

