# Upgrading an application from twig-bridge 2.x to 3.0

`vendor/spiral/twig-bridge/UPGRADE.md` explains each change; this file is the procedure. Work through every step;
each ends on a check over the application code (`app/`, `src/`, config, templates — not `vendor/`).

## 1. Dependencies

Set `"spiral/twig-bridge": "^3.0"` and run `composer update spiral/twig-bridge spiral/framework twig/twig -W`. Install
a PSR-17 implementation (`spiral/nyholm-bridge` or `nyholm/psr7`) if Composer asks for
`psr/http-factory-implementation`; require `spiral/core` / `spiral/views` directly if the app used them without
requiring `spiral/framework`.

Done when the update resolves and `composer show spiral/twig-bridge` reports 3.x.

## 2. Setup done on an environment

Find every place that configures a Twig environment taken from the engine: `getEnvironment(` calls followed by
`addFunction`, `addFilter`, `addTest`, `addGlobal`, `addExtension`, `addRuntimeLoader`, `getExtension(...)->set...`.
Move each one into a configurator registered in a bootloader's `init()` ([setup.md](setup.md#where-each-kind-of-setup-goes)).

Done when no code changes an environment returned by `getEnvironment()`.

## 3. Exceptions

Find `catch` blocks and `instanceof` checks on `Twig\Error\Error`, `RuntimeError`, `SyntaxError` or `LoaderError`
around rendering. Catch `Spiral\Views\Exception\ViewException` instead (it covers `RenderException` and
`SyntaxException`) and read the Twig error from `getPrevious()`. Find classes extending
`Spiral\Twig\Exception\ConfigException` or `SyntaxException` — both are final now; catch them by class or parent.

Done when every catch around rendering names a Spiral view exception and nothing extends the two final classes.

## 4. Escaping

List templates named `*.js.twig`, `*.json.twig`, `*.css.twig`, `*.txt.twig`: they now escape by extension (JavaScript,
CSS, none) instead of HTML. Review each one's output, especially `*.txt.twig` mails that print user data, or keep HTML
everywhere with `$twig->setOption('autoescape', 'html')`.

Done when each such template is reviewed or `autoescape` is set explicitly.

## 5. Cache

Find a Twig `cache` option in `setOption()` calls or `views/twig.php`. With the Spiral view cache off it now takes
effect: remove it to keep compiling in memory, or keep it with `auto_reload` enabled in development.

Done when the `cache` option is absent or intended.

## 6. Engines built by hand

Only for `new TwigEngine(...)`: the first argument is `?Twig\Cache\CacheInterface` — pass `null` where `true` or
`false` was passed.

Done when no `new TwigEngine(` passes a boolean.

## 7. Custom processors and contexts

Find classes implementing `Spiral\Views\ProcessorInterface` or `Spiral\Views\ContextInterface`. Processors now get
`Stringable` dependency values as strings from `resolveValue()`; a custom context is reduced to its dependencies, its
own `getID()` and `resolveValue()` are not called.

Done when no processor expects an object from `resolveValue()` and no custom context relies on its own `getID()` or
`resolveValue()`.

## 8. Locale switches around a fetched view

Find code that calls `$views->get()`, then changes the locale (`setLocale()`, `addDependency()`) and renders that view:
the view now keeps the locale it was fetched in ([rendering.md](rendering.md#locale-and-context)). Move the switch
before `get()`.

Done when no view is rendered after a locale switch that followed its `get()`, and the test suite is green.
