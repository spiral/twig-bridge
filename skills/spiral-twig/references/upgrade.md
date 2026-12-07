# Upgrading an application from twig-bridge 2.x to 3.0

`vendor/spiral/twig-bridge/UPGRADE.md` explains each change; this file is the procedure. Work through every step;
each ends on a check over the application code (`app/`, `src/`, config, templates — not `vendor/`).

## 1. Dependencies

The bridge 3.x requires only the Spiral components (`spiral/boot`, `config`, `core`, `files`, `views` 3.16+), while 2.x
pulled in the whole `spiral/framework`. In order:

1. If `spiral/framework` is missing from the app's own `require`, add it: `composer require spiral/framework:~3.16
   --no-update` (`~3.16` equals `^3.16` here; Windows shells strip `^`). An app that already lists the framework keeps
   its constraint when it allows 3.16 or later and raises it to `~3.16` otherwise. Without the framework in `require`,
   the update removes it and everything only it pulled in (console, HTTP, logging, mail), keeping just the five
   components. Dropping the framework is a separate migration, outside this procedure.
2. Set `"spiral/twig-bridge": "^3.0"` in `composer.json` and run
   `composer update spiral/twig-bridge spiral/framework twig/twig -W`.

Done when the update resolves, `composer show spiral/twig-bridge` reports 3.x, and `composer show spiral/framework`
reports 3.16 or later.

## 2. Setup done on an environment

Find every place that configures a Twig environment taken from the engine: `getEnvironment(` calls followed by
`addFunction`, `addFilter`, `addTest`, `addGlobal`, `addExtension`, `addRuntimeLoader`, `getExtension(...)->set...`.
Move each one into a configurator registered in a bootloader's `init()` ([setup.md](setup.md#where-each-kind-of-setup-goes)).
Where code looks up the `TwigEngine` in `ViewManager::getEngines()` only to use the environment, or builds a second
`Twig\Environment`, resolve `Twig\Environment` from the container instead, where it is used
([rendering.md](rendering.md#the-twig-environment-from-the-container)).

Done when no code changes an environment returned by `getEnvironment()` or the container.

## 3. An own `Twig\Environment` binding

`TwigBootloader` now binds `Twig\Environment` to the views' environment through its `BINDINGS`, which Spiral applies
for every bootloader of a kernel stage before any `init()`. Find bindings of `Twig\Environment` in the app's
bootloaders (`BINDINGS` / `SINGLETONS`, `bind()` / `bindSingleton()` calls), e.g. a separate Twig for mail. One
survives only when it is made after `TwigBootloader`'s: through `BINDINGS` / `SINGLETONS` of a bootloader loaded after
it in the same stage, or in `init()` / `boot()` of any bootloader of `TwigBootloader`'s stage or a later one. A binding
made in an earlier stage, its `boot()` included, is replaced. Code that should get the views' environment drops its own
binding instead.

Done when every remaining `Twig\Environment` binding is made in `TwigBootloader`'s stage or a later one, and none is a
`BINDINGS` / `SINGLETONS` entry of a bootloader loaded before it.

## 4. Exceptions

Find `catch` blocks and `instanceof` checks on `Twig\Error\Error`, `RuntimeError`, `SyntaxError` or `LoaderError`
around rendering. Catch `Spiral\Views\Exception\ViewException` instead (it covers `RenderException` and
`SyntaxException`) and read the Twig error from `getPrevious()`. Find classes extending
`Spiral\Twig\Exception\ConfigException` or `SyntaxException` — both are final now; catch them by class or parent.

Done when every catch around rendering names a Spiral view exception and nothing extends the two final classes.

## 5. Escaping

List templates named `*.js.twig`, `*.json.twig`, `*.css.twig`, `*.txt.twig`: they now escape by extension (JavaScript,
CSS, none) instead of HTML. Review each one's output, especially `*.txt.twig` mails that print user data, or keep HTML
everywhere with `$twig->setOption('autoescape', 'html')`.

Done when each such template is reviewed or `autoescape` is set explicitly.

## 6. Cache

Find a Twig `cache` option in `setOption()` calls or `views/twig.php`. With the Spiral view cache off it now takes
effect: remove it to keep compiling in memory, or keep it with `auto_reload` enabled in development.

Done when the `cache` option is absent or intended.

## 7. Engines built by hand

Only for `new TwigEngine(...)`: the first argument is `?Twig\Cache\CacheInterface` — pass `null` where `true` or
`false` was passed.

Done when no `new TwigEngine(` passes a boolean.

## 8. Custom processors and contexts

Find classes implementing `Spiral\Views\ProcessorInterface` or `Spiral\Views\ContextInterface`. Processors now get
`Stringable` dependency values as strings from `resolveValue()`; a custom context is reduced to its dependencies, its
own `getID()` and `resolveValue()` are not called.

Done when no processor expects an object from `resolveValue()` and no custom context relies on its own `getID()` or
`resolveValue()`.

## 9. Locale switches around a fetched view

Find code that calls `$views->get()`, then changes the locale (`setLocale()`, `addDependency()`) and renders that view:
the view now keeps the locale it was fetched in ([rendering.md](rendering.md#locale-and-context)). Move the switch
before `get()`.

Done when no view is rendered after a locale switch that followed its `get()`, and the test suite is green.
