---
name: spiral-twig-bridge
description: Twig templates in a Spiral application through spiral/twig-bridge — installing TwigBootloader, adding Twig extensions, functions, globals or runtime settings, rendering `*.twig` views per locale, using `Twig\Environment` from the container, escaping, the compiled-template cache, render and config errors, and upgrading from 2.x.
---

# spiral/twig-bridge

The bridge registers Twig as an engine of Spiral views: `*.twig` templates render through `ViewsInterface`, after
Spiral view processors (`@{...}` context values, `[[...]]` translations — the latter only with `spiral/framework`) have
rewritten their source.

`vendor/spiral/twig-bridge/README.md` is the API reference, and `UPGRADE.md` next to it describes the 2.x → 3.0
changes; the references below point into their sections.

## The model

- **One Twig `Environment` per view context.** A view context is the set of Spiral view dependency values (`locale`, a
  theme, …); each distinct set renders through its own environment, created on first use and kept as long as the engine.
- **A fetched view keeps its context.** `$views->get()` freezes the dependency values; the view and every template it
  includes, extends or embeds resolve in them.
- **Setup reaches every environment only through the bridge** — its config (options, extensions, processors,
  configurators) and hooks. An environment taken from `TwigEngine::getEnvironment($context)` or from the container is
  one context's environment.
- **`Twig\Environment` in the container is the views' own environment** of the view context active when it is
  resolved; the binding is not a singleton.

## Where to go

| Task | Read |
|---|---|
| Install the bridge, wire bootloaders, `config/views/twig.php`, add an extension, function, filter, global, processor or runtime setting | [references/setup.md](references/setup.md) |
| Render per locale, `[[...]]` vs `trans()`, global variables, the cache and deploys, render and config errors | [references/rendering.md](references/rendering.md) |
| Use Twig directly: `createTemplate()`, a library that takes a `Twig\Environment` | [references/rendering.md](references/rendering.md#the-twig-environment-from-the-container) |
| Escaping by template extension, templates with a dot in the name | README, section "Escaping by file extension" |
| Upgrade an application from twig-bridge 2.x to 3.0 | [references/upgrade.md](references/upgrade.md) |
