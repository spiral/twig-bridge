# Rendering

The exception classes and escaping by extension are listed in `vendor/spiral/twig-bridge/README.md`, sections "Errors"
and "Escaping by file extension".

## Locale and context

The view context is built from the view dependencies: the translator locale with `TranslatedCacheBootloader`, any
`ViewsBootloader::addCacheDependency()` dependency, `ViewManager::addDependency()` values.

```php
$translator->setLocale('ru');
$view = $views->get('mail/welcome');   // compiled for ru
$translator->setLocale('en');
$view->render($data);                  // still ru, includes and layout too
```

To render for a locale, switch it before `$views->get()` / `$views->render()`.

Keep dependency values to a small fixed set — locales, themes: each distinct set adds an environment to a
long-running worker's memory for the lifetime of the engine.

## `[[...]]` vs `trans()`

- `[[Hello]]` is translated at compile time by `LocaleProcessor`, in the view context's locale and the per-view
  `view-*` domain; the result is cached per locale.
- `trans()`, `|trans` and `locale()` (`TranslatorExtension`, present when `TranslatorInterface` is bound) run at render
  time with the translator's current locale and the default `messages` domain. On a view fetched in another locale,
  pass the locale explicitly: `trans('Hello', {}, null, 'ru')`.

## Global variables

`Spiral\Views\GlobalVariablesInterface` values are merged into the data by `ViewsInterface::render()` only.
`$views->get($name)->render($data)` renders with `$data` alone; pass what the template needs in `$data` there.

## The Twig environment from the container

`$container->get(Twig\Environment::class)` returns the environment the `ViewManager` singleton renders through in the
view context active at that moment. When `ViewsInterface` is that `ViewManager` or a decorator over it, this is the
views' own instance, not a second Twig; a decorator over another `ViewManager` instance still gets the singleton's
environment, and the singleton is created then if needed. Use it for Twig-level work: `createTemplate()` from a string,
a library that takes a `Twig\Environment`. Render views through `ViewsInterface`, which merges global variables and
uses the view cache. The locale is part of the context only with `TranslatedCacheBootloader`.

- The binding is not a singleton. An environment injected into a singleton's constructor keeps the context the
  singleton was created in; to follow the locale, inject `Psr\Container\ContainerInterface` and resolve it where it is
  used, or declare a binding of your own for a factory. The container does not inject a `\Closure` by itself.
- Set up Twig through configurators and hooks ([setup.md](setup.md#where-each-kind-of-setup-goes)), not on this
  environment: a change there reaches one context. Resolving `Twig\Environment` inside a configurator or hook for the
  context it sets up throws a `LogicException` wrapped in a container exception.
- A Twig extension or configurator class taking `Twig\Environment` in its constructor cannot be built: creating the
  engine fails at once with a container error, trace `ViewsInterface` → `ViewManager` → `TwigEngine` → the class →
  `Twig\Environment`, root cause ``Can't autowire `Spiral\Views\ViewsInterface` `` or
  ``Can't autowire `Twig\Loader\LoaderInterface` ``. Take the environment in the runtime method instead:
  `['needs_environment' => true]` on a `TwigFunction` / `TwigFilter`, or the configurator's `configure()` argument.
- A template from `createTemplate()` skips the view processors, so `[[...]]` and `@{...}` in that string stay as
  text; templates it includes or extends are processed in the environment's context.
- The binding reads `ViewsInterface` and `ViewManager` of the root container: a `ViewsInterface` rebound in a child
  scope (`runScope(new Scope(...))`, `runScoped()`) is not consulted; the deprecated array form `runScope([...])`
  rebinds in the root container itself, so it is. With several Twig engines it is the first one's, the engine
  `ViewManager` renders `.twig` views through.
- `$container->has(Twig\Environment::class)` is true even without a Twig engine; `get()` then throws
  `Spiral\Core\Exception\Container\NotFoundException` (PSR `NotFoundExceptionInterface`) with a
  `Spiral\Views\Exception\EngineException` in `getPrevious()`.

## The cache

- The Spiral view cache is on when `VIEW_CACHE` is true, and by default whenever `DEBUG` is off — so in production.
  Compiled templates go to the view cache directory and the Twig `cache` option is ignored. Edited templates stay stale
  until the cache is reset: run `php app.php views:reset` (or `views:compile` to warm it up) on every deploy. These
  commands ship with `spiral/framework`; an app on the components alone empties the view cache directory
  (`ViewsConfig::getCacheDirectory()`) on deploy, as `views:reset` does — `ViewsInterface::reset($path)` and
  `compile($path)` handle one template each.
- With the view cache off, a Twig `cache` option applies; without it templates compile in memory per process. With a
  `cache` directory set, also set `auto_reload` (or `debug`): Twig's default is off, and edited templates stay stale.
  `views:reset` leaves a Twig-managed cache alone.

## Errors

- A syntax error in the rendered template itself throws `Spiral\Twig\Exception\SyntaxException` from
  `$views->render()`, `get()` and `compile()`. Everything raised while a view renders — included templates and layouts
  too — throws `Spiral\Views\Exception\RenderException`, with the Twig error in `getPrevious()`. Catch
  `Spiral\Views\Exception\ViewException` around `$views->render()` to cover both.
- A view name that matches no template throws `ViewException` ("Unable to detect view engine") before Twig is involved.
- A configurator or hook runs when an environment is created — on the first `get()` / `render()` of each view context —
  and its exception propagates from there as is.
- `Spiral\Twig\Exception\ConfigException` is raised while the container builds the engine, so it arrives wrapped in
  `Spiral\Core\Exception\Container\NotFoundException` ("Can't resolve `Spiral\Views\ViewsInterface`"). Walk
  `getPrevious()` to find it.
