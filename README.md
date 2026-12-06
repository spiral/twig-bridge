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

Requires PHP 8.2+, Spiral components 3.16+ (`spiral/boot`, `config`, `core`, `files`, `views` — all part of `spiral/framework`) and Twig 3.31.1+. `spiral/translator` is optional. Upgrading from 2.x: see [UPGRADE.md](UPGRADE.md).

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

### Setting up the Twig environment

The engine keeps a Twig `Environment` per view context: a context with `locale=en` and one with `locale=ru` render
through two environments. A change made to the environment returned by `TwigEngine::getEnvironment($context)` stays in
that one context, so set up Twig in one of the two ways below, which reach all of them.

Twig accepts new extensions, functions, filters, tests and globals only until the environment initializes its
extensions, which happens on its first compile or render, and throws a `LogicException` after that. Add those with a
**configurator**, which runs on every new environment before that point. Register configurators in a bootloader's
`init()`: once anything has created the engine, its config is frozen and `addConfigurator()` throws a
`ConfigDeliveredException`. A configurator only adds to the environment: reading from it through `getFunction()`,
`getFilters()`, `getTests()`, `getTokenParsers()` and the like initializes the extensions too, so the configurators
and hooks that run after it fail on their structural changes.

```php
use Spiral\Boot\Bootloader\Bootloader;
use Spiral\Twig\Bootloader\TwigBootloader;
use Twig\Environment;
use Twig\TwigFunction;

class TwigSetupBootloader extends Bootloader
{
    public function init(TwigBootloader $twig): void
    {
        $twig->addConfigurator(static function (Environment $env): void {
            $env->addFunction(new TwigFunction('asset', static fn(string $path): string => '/build/' . $path));
            $env->addGlobal('app_name', 'Spiral');
        });
        $twig->addConfigurator(MyConfigurator::class);
    }
}
```

A configurator is a closure that takes the `Twig\Environment`, by value, as its only argument, or an object, an
`Autowire` or a class name of a class implementing `Spiral\Twig\EnvironmentConfiguratorInterface`. A string is always
read as a class name. Other callables, invokable objects and strings such as `'strlen'` included, are not accepted: a
configurator of the wrong shape throws `Spiral\Twig\Exception\ConfigException` when the engine is created. The same
values can live in `config/views/twig.php` under the `configurators` key.

Runtime state may change at any time: runtime loaders, values of globals that already exist, `CoreExtension` settings
such as the timezone. To change it once the engine exists, pass a **hook** to `TwigEngine::configure()`: a closure or an
`EnvironmentConfiguratorInterface`, as for configurators. It runs on every environment created so far and on each one
created later:

```php
use Spiral\Boot\Bootloader\Bootloader;
use Spiral\Boot\EnvironmentInterface;
use Spiral\Twig\TwigEngine;
use Twig\Environment;
use Twig\Extension\CoreExtension;

class TwigTimezoneBootloader extends Bootloader
{
    public function boot(TwigEngine $engine, EnvironmentInterface $env): void
    {
        $timezone = (string) $env->get('APP_TIMEZONE', 'UTC');

        $engine->configure(
            static fn(Environment $twig) => $twig->getExtension(CoreExtension::class)->setTimezone($timezone),
        );
    }
}
```

Call `configure()` once, while the application boots, not per request: hooks are kept for the lifetime of the engine,
and the environments are shared by all requests, so in a long-running worker a per-request hook leaks into concurrent
requests and piles up. Pass per-request data in the render data or through `Spiral\Views\GlobalVariablesInterface`. A
hook or configurator cannot call `configure()` itself: that throws a `LogicException`. This is tracked per fiber, so
a fiber started inside a hook or configurator is not covered.

The hook also reaches the engine that `ViewsInterface` renders through: `ViewManager` keeps a copy of the engine made by
`withLoader()`, and the copies share their hooks. A hook that throws, e.g. on a new function once an environment is
initialized, is not kept; what it changed in other environments before stays.

### The Twig environment as a service

The container resolves `Twig\Environment` to the environment `ViewManager` renders through in the view context active
at that moment, e.g. the current locale. When `ViewsInterface` is the `ViewManager`, or a decorator over the
`ViewManager` singleton, this is the same instance the views use, not a second Twig. A decorator over another
`ViewManager` instance does not count: the environment comes from the `Spiral\Views\ViewManager` singleton, which is
created then if nothing has created it yet. Take the environment for integrations that work with Twig directly:
rendering a template from a string with `createTemplate()`, or a third-party library that expects a `Twig\Environment`.
Render views through `ViewsInterface`: it compiles each view for its context, merges the global variables and uses the
view cache.

```php
use Twig\Environment;

// Spiral\Bootloader\Views\TranslatedCacheBootloader (spiral/framework) makes the locale part of the view context.
$translator->setLocale('ru');
$html = $container->get(Environment::class)
    ->createTemplate('{% include "mail/footer" %}')
    ->render(['user' => $user]);    // `mail/footer` resolves in the ru context
```

A template made by `createTemplate()` does not pass through the view processors, so `[[...]]` and `@{...}` in that
string stay as they are; templates it includes or extends are processed in the environment's context.

The binding is not a singleton: every resolve returns the environment of the context active at that moment. An
`Environment` injected into a singleton's constructor stays the environment of the context the singleton was created in.
To follow the current locale, inject `Psr\Container\ContainerInterface` and resolve `Twig\Environment` where it is used,
or declare a binding of your own for a factory that does.

Do not set up Twig through this environment: a function or global added to it reaches one view context only. Use a
configurator or `TwigEngine::configure()`. A configurator or hook that resolves `Twig\Environment` while setting up the
environment of the same context gets a `LogicException`, wrapped in a container exception.

A Twig extension, processor or configurator class that takes `Twig\Environment`, `ViewsInterface`, `ViewManager` or
`TwigEngine` in its constructor, directly or through a service it takes, cannot be built: they all belong to the engine
being created. Creating the engine fails at once with a container exception whose resolving trace names the class. Its
root cause is usually a `Spiral\Twig\Exception\ConfigException`; when the type the class takes is itself the first thing
resolved, the container reports it instead — ``Can't autowire `Spiral\Views\ViewsInterface` ``, or for
`Twig\Environment` ``Can't autowire `Twig\Loader\LoaderInterface` ``. In that last case an application that binds the
loader gets no error at all: the class quietly holds a separate, unconfigured environment. Take the environment as an
argument of the runtime method: `new TwigFunction('name', $callable, ['needs_environment' => true])`, the same for
`TwigFilter`, or the configurator's `configure(Environment $environment)`; resolve the views where they are used. A
class given its own environment — through `new Autowire(Ext::class, ['environment' => $twig])`, or a `Twig\Environment`
the application binds itself — is built as usual.

The binding reads `ViewsInterface` and `ViewManager` of the root container. A `ViewsInterface` rebound in a child scope,
through `runScope(new Scope(...))` or `runScoped()`, is not consulted; the deprecated `runScope([...])` with an array
replaces the binding in the root container itself for its duration, so it is. With several Twig engines, it is the
environment of the first one, the engine `ViewManager` renders `.twig` views through.

`$container->has(Twig\Environment::class)` is true even when the views have no Twig engine. Resolving it then throws
`Spiral\Core\Exception\Container\NotFoundException` (a PSR `NotFoundExceptionInterface`) with a
`Spiral\Views\Exception\EngineException` in `getPrevious()`.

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
- An invalid `config/views/twig.php` entry, or an extension, processor or configurator of the wrong type, throws
  `Spiral\Twig\Exception\ConfigException` when the engine is created.

`catch (\Spiral\Views\Exception\ViewException $e)` covers rendering and syntax errors.

## Translation

When `Spiral\Translator\TranslatorInterface` is bound (by the framework's `I18nBootloader`, or by the application
itself when it uses `spiral/translator` without the framework), templates get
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
> - With `autoRegister` enabled (the framework's `I18nBootloader` enables it in debug mode) every missing string is
>   saved to the locale catalogue, so translate only static strings, not user content like `comment.body|trans`.
> - `i18n:index` (a `spiral/framework` command) scans PHP code only, so `trans` strings from templates reach the
>   catalogue only through `autoRegister` when the page renders.
> - If your own extension defines `trans` or `locale`, it takes precedence over the bundled one.

## Agent skills

The bridge comes with the `spiral-twig-bridge` [Agent Skill](https://agentskills.io) for coding agents such as Claude
Code and Codex, so an agent can wire the bootloaders, add Twig functions and runtime settings in the right place,
render per locale, handle render errors and upgrade an app from 2.x.

Install the [llm/skills](https://github.com/roxblnfk/skills) Composer plugin:

```bash
composer require --dev llm/skills
```

On every `composer install` and `update` the plugin copies the skills of the project's packages into `.agents/skills/`,
so they match the installed version of the bridge. The first time, it offers to link them into the agent directories
the project has, such as `.claude/skills/` for Claude Code.

### Set up by hand

If you skipped the first-run offer or installed with `--no-interaction`, create `skills.json` next to `composer.json`
and run `composer skills:update`. A `.claude/skills/` that already holds files has to be moved out of the way first.

```json
{"aliases": [".claude/skills"]}
```

`composer skills:show` lists the skills found and where they come from.
