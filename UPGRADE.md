# Upgrading from 2.x to 3.0

## Requirements

PHP stays at `^8.2`. The minimum versions of the dependencies go up ([#41](https://github.com/spiral/twig-bridge/pull/41)):

| Package            | 2.x      | 3.0       |
|--------------------|----------|-----------|
| `spiral/framework` | `^3.0`   | `^3.16`   |
| `twig/twig`        | `^3.3.3` | `^3.31.1` |

```bash
composer update spiral/framework twig/twig
```

- spiral/framework 3.16+ requires a PSR-17 implementation. If Composer reports a missing
  `psr/http-factory-implementation`, install one, e.g. `spiral/nyholm-bridge` or `nyholm/psr7`.
- `spiral/core` and `spiral/views` are no longer required directly: `spiral/framework` replaces them. If you relied on this
  package to pull them in on their own, require them (or `spiral/framework`) yourself.

## Escaping

The Twig `autoescape` option now defaults to `'name'`: the escaper follows the template extension instead of always being
HTML ([#31](https://github.com/spiral/twig-bridge/issues/31), [#37](https://github.com/spiral/twig-bridge/pull/37)).

| Template                        | 2.x  | 3.0        |
|---------------------------------|------|------------|
| `*.js.twig`, `*.json.twig`      | HTML | JavaScript |
| `*.css.twig`                    | HTML | CSS        |
| `*.txt.twig`                    | HTML | none       |
| anything else, e.g. `page.twig` | HTML | HTML       |

Check the output of `*.js.twig`, `*.json.twig`, `*.css.twig` and `*.txt.twig` templates. To keep the 2.x behaviour, set
the option explicitly, in a bootloader:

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

An explicit value, including `false`, always wins over the default.

## Cache

With the Spiral view cache disabled, the Twig `cache` option set through `setOption()` or `config/views/twig.php` now
takes effect; 2.x always replaced it with `false` ([#32](https://github.com/spiral/twig-bridge/issues/32),
[#40](https://github.com/spiral/twig-bridge/pull/40)). With the view cache enabled nothing changes: compiled templates go
to the view cache directory and the option is ignored.

- If your app sets the `cache` option while the view cache is disabled, compiled templates now land in that directory.
  Remove the option to keep compiling in memory.
- `$views->reset()` clears compiled templates only in the Spiral view cache. For a Twig-managed cache rely on
  `auto_reload` or clear the directory yourself.

## Exceptions

### Render errors

`TwigView::render()` and `renderBlock()` wrap any error raised while rendering into
`Spiral\Views\Exception\RenderException`, as `ViewInterface` promises
([#30](https://github.com/spiral/twig-bridge/issues/30), [#38](https://github.com/spiral/twig-bridge/pull/38)). In 2.x
errors from template code, included templates and layouts came out as raw `Twig\Error\*`.

Before:

```php
try {
    $views->render('page', $data);
} catch (\Twig\Error\RuntimeError $e) {
    // ...
}
```

After:

```php
try {
    $views->render('page', $data);
} catch (\Spiral\Views\Exception\RenderException $e) {
    $twigError = $e->getPrevious();
}
```

| Cause                                                                     | Previous exception of `RenderException`                       |
|---------------------------------------------------------------------------|---------------------------------------------------------------|
| template code threw, `strict_variables`, unknown block in `renderBlock()` | `Twig\Error\RuntimeError`; its own previous is your exception |
| syntax error in an included template or a layout                          | `Twig\Error\SyntaxError`                                      |
| missing include or layout                                                 | `Twig\Error\LoaderError`                                      |

The message, code, file and line are copied from the Twig error, so they point at the template.

A syntax error in the rendered template itself is unchanged: it is still `Spiral\Twig\Exception\SyntaxException`.
`catch (\Spiral\Views\Exception\ViewException $e)` covers both.

### Final exception classes

`Spiral\Twig\Exception\ConfigException` and `Spiral\Twig\Exception\SyntaxException` are now `final`
([#42](https://github.com/spiral/twig-bridge/pull/42)). Catch them by class or by their parents (`\RuntimeException`,
`Spiral\Views\Exception\CompileException`) instead of extending them.

### Invalid configuration

The engine now throws `ConfigException` while it is created if ([#42](https://github.com/spiral/twig-bridge/pull/42)):

- the `options`, `extensions` or `processors` entry of `config/views/twig.php` is not an array;
- an extension or processor is an empty string;
- an extension or processor resolves to an object that is not a `Twig\Extension\ExtensionInterface` /
  `Spiral\Views\ProcessorInterface`.

In 2.x these failed later with a `TypeError` or `Error`.

## API

Only matters if you create or extend `TwigEngine` yourself ([#42](https://github.com/spiral/twig-bridge/pull/42)).

- `TwigEngine::__construct()`: `$cache` is `?Twig\Cache\CacheInterface` instead of `CacheInterface|bool|null`. Pass
  `null` where you passed `true` or `false`; the Twig `cache` option controls Twig's own cache.

  ```php
  // 2.x
  new TwigEngine(false, $options, $extensions, $processors);
  // 3.0
  new TwigEngine(null, $options, $extensions, $processors);
  ```

- `TwigEngine::withLoader()` returns `self` (was `EngineInterface`), `TwigEngine::get()` returns `TwigView`
  (was `ViewInterface`).
- `TwigEngine::EXTENSION` and `TwigEngine::normalize()` are private (were protected).
- `TwigConfig::getExtensions()` and `getProcessors()` return `list<Autowire|object>`: objects from the config are
  returned as is (the 2.x docblock said `Autowire[]`).
