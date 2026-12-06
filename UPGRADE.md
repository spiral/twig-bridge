# Upgrading from 2.x to 3.0

## Requirements

PHP stays at `^8.2`. The minimum versions of the dependencies go up, and the package requires the Spiral components it
uses instead of the whole `spiral/framework` ([#41](https://github.com/spiral/twig-bridge/pull/41),
[#54](https://github.com/spiral/twig-bridge/pull/54)):

| Package                                                                      | 2.x                                                          | 3.0       |
|------------------------------------------------------------------------------|--------------------------------------------------------------|-----------|
| Spiral components (`spiral/boot`, `config`, `core`, `files`, `views`)        | `spiral/framework`, `spiral/core`, `spiral/views` `^3.0`     | `^3.16`   |
| `twig/twig`                                                                  | `^3.3.3`                                                     | `^3.31.1` |

2.x always installed `spiral/framework`, so an application may use it without listing it in its own `require`. If the
framework is missing from the application's `require`, add it **before** updating — otherwise the update removes the
framework and everything only it pulled in (console, HTTP, logging, mail, …), keeping just the five components:

```bash
composer require spiral/framework:~3.16 --no-update
```

(`~3.16` means `>=3.16 <4.0`, like `^3.16`; it is written without `^` because Windows shells strip that character.
An application that already lists the framework keeps its own constraint if it allows 3.16 or later, and raises it to
`~3.16` otherwise.)

Then set `"spiral/twig-bridge": "^3.0"` in `composer.json` and update:

```bash
composer update spiral/twig-bridge spiral/framework twig/twig -W
```

Dropping the framework and keeping only the components is a separate migration: before it, run the update with
`--dry-run` and check that none of the packages it removes is used by the application.

- `spiral/framework` 3.16+ replaces the components, so an application on the framework gets nothing else new.
- `spiral/translator` is optional (`suggest`): the `trans` function/filter and `locale()` work whenever
  `TranslatorInterface` is bound. `[[...]]` locale blocks still need `spiral/framework`: their `LocaleProcessor` and the
  `TranslatedCacheBootloader` that binds it ship with the framework.
- `spiral/framework` requires a PSR-17 implementation (`psr/http-factory-implementation`), as every stable 3.x release
  did, so an application on 2.x already has one.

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

## One Twig environment per view context

In 2.x the engine had a single Twig `Environment` and switched its loader to the context of each compile, so a template
included while rendering could resolve in another request's locale or theme. The engine now keeps an environment per
view context ([#51](https://github.com/spiral/twig-bridge/issues/51),
[#52](https://github.com/spiral/twig-bridge/pull/52)), and `TwigEngine::getEnvironment($context)` returns the one of the
given context. Anything set on that environment applies to that context only: the other environments are created
without it.

Move such setup to a configurator, which runs on every new environment before its extensions are initialized:

```php
// 2.x
foreach ($container->get(ViewManager::class)->getEngines() as $engine) {
    if ($engine instanceof TwigEngine) {
        $environment = $engine->getEnvironment(new ViewContext());
        $environment->addFunction(new TwigFunction('asset', $asset));
        $environment->getExtension(CoreExtension::class)->setTimezone('Europe/Paris');
    }
}

// 3.0, in a bootloader's init()
$twig->addConfigurator(static function (Environment $environment) use ($asset): void {
    $environment->addFunction(new TwigFunction('asset', $asset));
    $environment->getExtension(CoreExtension::class)->setTimezone('Europe/Paris');
});
```

A configurator is a closure taking the `Twig\Environment`, by value, as its only argument, or an object, an `Autowire` or
a class name of a class implementing `Spiral\Twig\EnvironmentConfiguratorInterface`; `config/views/twig.php` takes the
same values under `configurators`.

For runtime state (runtime loaders, values of existing globals, `CoreExtension` settings) changed after the engine is
created, call `TwigEngine::configure()` once while the application boots: the hook runs on every existing environment
and on each later one, including those of the engine inside `ViewManager`. New functions, filters, tests, extensions and
globals still have to come from a configurator: Twig rejects them once an environment has initialized its extensions,
which happens on its first compile or render.

Dependency values that are `Stringable` objects now reach processors through `resolveValue()` as strings.

The context is reduced to its dependency values: a custom `ContextInterface` implementation is not consulted for its
`getID()` or `resolveValue()`. Each distinct set of values gets its own environment, kept for the lifetime of the
engine, so keep dependency values to a small fixed set.

## The Twig environment in the container

New in 3.0 ([#10](https://github.com/spiral/twig-bridge/issues/10)): the container resolves `Twig\Environment` to the
environment the `ViewManager` singleton renders through in the view context active at that moment. Libraries built on
Twig no longer need the engine from `ViewManager::getEngines()` or a second Twig instance:

```php
// 2.x
foreach ($container->get(ViewManager::class)->getEngines() as $engine) {
    if ($engine instanceof TwigEngine) {
        $environment = $engine->getEnvironment(new ViewContext());
        break;
    }
}

// 3.0
$environment = $container->get(Environment::class);
```

The binding is not a singleton, so a singleton that takes the environment in its constructor keeps the context of the
moment it was created; resolve the environment where it is used to follow the current locale. Set up Twig through
configurators and `TwigEngine::configure()`, not through this environment, which belongs to one view context. See
"The Twig environment as a service" in the README.

`TwigBootloader` now owns the `Twig\Environment` binding, declared in its `BINDINGS`, which Spiral applies for every
bootloader of a kernel stage before any `init()`. An application that binds `Twig\Environment` itself, e.g. to a
separate Twig for mail, keeps its binding only when it is made after `TwigBootloader`'s: through `BINDINGS` or
`SINGLETONS` of a bootloader loaded after it in the same stage, or in `init()` / `boot()` of any bootloader of
`TwigBootloader`'s stage or a later one. A binding made in an earlier stage, in its `boot()` too, is replaced.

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
- `TwigEngine::__construct()` takes the configurators as a fifth argument, `$configurators`.
- `TwigConfig::getExtensions()` and `getProcessors()` return `list<Autowire|object>`: objects from the config are
  returned as is (the 2.x docblock said `Autowire[]`).
