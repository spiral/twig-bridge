<p align="center">
    <a href="https://spiral.dev"><img alt="Spiral Framework" src="https://github.com/spiral/.github/raw/main/logo.svg" style="display: block"></a>
</p>

<p align="center">Twig template engine for Spiral Framework</p>

<div align="center">

[![Documentation](https://img.shields.io/badge/Documentation-blue?style=for-the-badge&logo=gitbook&logoColor=white)](https://spiral.dev/docs/views-twig)
[![Sponsor](https://img.shields.io/static/v1?style=for-the-badge&label=&message=Sponsor&logo=githubsponsors&logoColor=white&color=%23EA4AAA)](https://github.com/sponsors/spiral)

[![Psalm Level](https://shepherd.dev/github/spiral/twig-bridge/level.svg)](https://shepherd.dev/github/spiral/twig-bridge)
[![Type Coverage](https://shepherd.dev/github/spiral/twig-bridge/coverage.svg)](https://shepherd.dev/github/spiral/twig-bridge)
[![Codecov](https://codecov.io/gh/spiral/twig-bridge/branch/3.x/graph/badge.svg)](https://app.codecov.io/gh/spiral/twig-bridge/tree/3.x)

</div>

<br />

This package registers [Twig](https://twig.symfony.com) as an engine of the Spiral views component, so `*.twig` templates
render through `ViewsInterface` together with Spiral's view processors, cache and translator.

## Get Started

### Installation

```bash
composer require spiral/twig-bridge
```

[![PHP](https://img.shields.io/packagist/php-v/spiral/twig-bridge.svg?style=flat-square&logo=php)](https://packagist.org/packages/spiral/twig-bridge)
[![Latest Version on Packagist](https://img.shields.io/packagist/v/spiral/twig-bridge.svg?style=flat-square&logo=packagist)](https://packagist.org/packages/spiral/twig-bridge)
[![License](https://img.shields.io/packagist/l/spiral/twig-bridge.svg?style=flat-square)](LICENSE)
[![Total Downloads](https://img.shields.io/packagist/dt/spiral/twig-bridge.svg?style=flat-square)](https://packagist.org/packages/spiral/twig-bridge/stats)

Requires PHP 8.2+, Spiral Framework 3.16+ and Twig 3.31.1+. Upgrading from 2.x: see [UPGRADE.md](UPGRADE.md).

Add `Spiral\Twig\Bootloader\TwigBootloader` to the bootloaders of your application:

```php
class App extends Kernel
{
    protected const LOAD = [
        // ...

        Spiral\Twig\Bootloader\TwigBootloader::class,
    ];
}
```

Templates also get a `get()` function that returns an entry from the container: `{{ get('<binding>') }}`.

### Configuration

Request `Spiral\Twig\Bootloader\TwigBootloader` in your bootloader to configure the engine before it is created:

```php
class TwigExtensionBootloader extends Bootloader
{
    public function init(TwigBootloader $twig): void
    {
        $twig->setOption('strict_variables', true);
        $twig->addExtension(MyExtension::class);
        $twig->addProcessor(MyProcessor::class);
    }
}
```

- `setOption()` sets an option of the Twig `Environment`.
- `addExtension()` and `addProcessor()` take a class name, an `Autowire` or an object. Processors are Spiral view
  processors (`Spiral\Views\ProcessorInterface`) applied to the template source before Twig compiles it.

The same values can live in `config/views/twig.php` under the `options`, `extensions` and `processors` keys. A key set
there replaces the bootloader default: an `extensions` list drops the built-in `ContainerExtension` unless you list it.

Compiled templates go to the Spiral view cache when it is enabled (`VIEW_CACHE`, `cache.enable` in `config/views.php`),
and the Twig `cache` option is ignored then. With the view cache disabled, the `cache` option applies, e.g.
`$twig->setOption('cache', directory('runtime') . 'twig')`.

### Escaping by file extension

The engine sets the Twig `autoescape` option to `'name'`, so the escaping strategy follows the template extension. The
`.twig` suffix is ignored, the extension before it decides:

| Template                        | Escaping   |
|---------------------------------|------------|
| `*.js.twig`, `*.json.twig`      | JavaScript |
| `*.css.twig`                    | CSS        |
| `*.txt.twig`                    | none       |
| anything else, e.g. `page.twig` | HTML       |

Render such templates by their full file name, e.g. `$views->render('script.js.twig', [...])`: a name with a dot is
looked up as is.

To escape every template as HTML, as Twig does by default, set the option explicitly:

```php
$twig->setOption('autoescape', 'html');
```

or in `config/views/twig.php`:

```php
return [
    'options' => [
        'autoescape' => 'html',
    ],
];
```

### Errors

- An error raised while rendering, including one in an included template or a layout, comes out as
  `Spiral\Views\Exception\RenderException`; the Twig error is its previous exception, and the file and line point at the
  template.
- A syntax error in the rendered template itself comes out as `Spiral\Twig\Exception\SyntaxException`, a
  `Spiral\Views\Exception\CompileException`.
- An invalid `config/views/twig.php` entry, or an extension or processor of the wrong type, throws
  `Spiral\Twig\Exception\ConfigException` when the engine is created.

`catch (\Spiral\Views\Exception\ViewException $e)` covers rendering and syntax errors.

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
