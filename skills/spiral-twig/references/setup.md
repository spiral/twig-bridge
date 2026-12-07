# Installing and setting up the bridge

API details live in `vendor/spiral/twig-bridge/README.md`, sections "Configuration" and "Setting up the Twig
environment".

## Installation

1. `composer require spiral/twig-bridge`.
2. Add `Spiral\Twig\Bootloader\TwigBootloader` to the kernel's bootloaders.
3. Put templates as `*.twig` files into a views directory (`app/views`, or a namespace added with
   `ViewsBootloader::addDirectory()`), and render them by name without `.twig`: `$views->render('home', $data)`. A name
   containing a dot is looked up as is, so render `mail.txt.twig` by its full file name.

Done when a template renders through `ViewsInterface` and `{{ get('<binding>') }}` resolves a container entry.

## Kernel stages

`TwigBootloader::init()` enables `[[...]]` translation blocks only when `Spiral\Translator\Views\LocaleProcessor` is
already bound, and `Spiral\Bootloader\Views\TranslatedCacheBootloader` binds it. Within one kernel stage the order does
not matter — Spiral binds every bootloader's singletons before running any `init()`. Load `TranslatedCacheBootloader`
in the same stage as `TwigBootloader` or an earlier one: with `TwigBootloader` in `LOAD` and `TranslatedCacheBootloader`
in `APP` (or booted later), `[[...]]` stays in the output as plain text. Both classes ship with `spiral/framework`: an
app built on the Spiral components alone has no `[[...]]` blocks — only `trans()` and `locale()`, once it binds a
translator itself.

## The config file replaces lists

The config file is `views/twig.php` in the application's config directory (`app/config/` in the Spiral skeleton). Its
keys (`options`, `extensions`, `processors`, `configurators`) replace the bootloader defaults key by key:

- an `extensions` list drops the built-in `Spiral\Twig\Extension\ContainerExtension` (the `get()` function) unless it
  lists it;
- a `processors` list drops `Spiral\Views\Processor\ContextProcessor` (the `@{...}` blocks) unless it lists it.

`TwigBootloader` calls (`setOption()`, `addExtension()`, `addProcessor()`, `addConfigurator()`) append on top of the
file, so add through them and keep the file for replacing a list on purpose.

## Where each kind of setup goes

| What | Where |
|---|---|
| A Twig option (`strict_variables`, `autoescape`, `cache`, `auto_reload`) | `$twig->setOption()` in `init()`, or `options` |
| A class implementing `Twig\Extension\ExtensionInterface` | `$twig->addExtension()` in `init()`, or `extensions` |
| A function, filter, test, global, runtime loader, `CoreExtension` timezone or formats | a configurator: `$twig->addConfigurator()` in `init()`, or `configurators` |
| A runtime change that has to happen after the engine exists | a hook: `TwigEngine::configure()`, called once in a `boot()` of the last kernel stage |
| A source rewrite before compilation | a `Spiral\Views\ProcessorInterface`: `$twig->addProcessor()` |
| Per-request data | the render data, or `Spiral\Views\GlobalVariablesInterface` ([rendering.md](rendering.md#global-variables)) |

A configurator class that needs services takes them through its constructor: register it as a class name or an
`Autowire`, and the container builds it when the engine is created. The environment itself comes as the argument of
`configure()`: resolving `Twig\Environment` inside a configurator or hook throws a `LogicException`, and a configurator
or extension taking `Twig\Environment` in its constructor cannot be built
([rendering.md](rendering.md#the-twig-environment-from-the-container)).

A configurator only adds to the environment. Reading from it — `getFunction()`, `getFilters()`, `getTests()`,
`getTokenParsers()` and the like — initializes the extensions, and every configurator and hook that runs after it then
fails on its structural changes with a `LogicException`.

## Creating the engine freezes the config

Resolving `TwigEngine`, `ViewsInterface`, `ViewManager` or `Twig\Environment` creates the engine, which freezes the `views` and
`views/twig` configs. From then on `ViewsBootloader::addDirectory()`, `addCacheDependency()` and every `TwigBootloader`
method throw `Spiral\Config\Exception\ConfigDeliveredException` — in the bootloaders of later stages and in `boot()`
methods that run after. Keep such a resolve, a hook included, in a `boot()` of the last kernel stage; inject views into
services, controllers and commands, which run after booting.
