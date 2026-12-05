# Changelog

## [3.0.0](https://github.com/spiral/twig-bridge/compare/v2.1.0...v3.0.0) (2026-12-05)


### ⚠ BREAKING CHANGES

* require Twig 3.31.1 and Spiral Framework 3.16 ([#41](https://github.com/spiral/twig-bridge/issues/41))
* the package requires twig/twig ^3.31.1 and spiral/framework ^3.16, and no longer lists spiral/core and spiral/views (they come with spiral/framework). The application also needs a psr/http-factory-implementation, which spiral/framework 3.16+ requires.
* with the Spiral view cache disabled, a Twig `cache` option set in the application is now applied, and compiled templates are written there. Remove the option to keep compiling in memory.
* the Twig `autoescape` option now defaults to `'name'`: `*.js.twig`/`*.json.twig` get JavaScript escaping, `*.css.twig` CSS escaping, `*.txt.twig` none. Set `autoescape` to `'html'` to restore the previous behaviour.
* TwigView::render() and renderBlock() throw Spiral\Views\Exception\RenderException instead of Twig\Error\RuntimeError, SyntaxError or LoaderError; the original Twig error is available through getPrevious().

### Features

* escape templates by file extension by default ([#37](https://github.com/spiral/twig-bridge/issues/37)) ([bc5af8f](https://github.com/spiral/twig-bridge/commit/bc5af8fe1c0126555f00728d2af680d4633c6f60))
* require Twig 3.31.1 and Spiral Framework 3.16 ([#41](https://github.com/spiral/twig-bridge/issues/41)) ([4c2ae9a](https://github.com/spiral/twig-bridge/commit/4c2ae9aa321891e8819852438c157d5df856626a))
* respect the Twig cache option when the view cache is disabled ([#40](https://github.com/spiral/twig-bridge/issues/40)) ([e98db38](https://github.com/spiral/twig-bridge/commit/e98db3863f7620534c0fcdf78e2c9b996d1fae6c))


### Bug Fixes

* wrap errors raised while rendering into RenderException ([#38](https://github.com/spiral/twig-bridge/issues/38)) ([afd63e6](https://github.com/spiral/twig-bridge/commit/afd63e6627ae93e54b36c3ffe99fa02173b50ba7))


### Build System

* install Psalm from the root require-dev ([4c2ae9a](https://github.com/spiral/twig-bridge/commit/4c2ae9aa321891e8819852438c157d5df856626a))

## [2.1.0](https://github.com/spiral/twig-bridge/compare/v2.0.1...v2.1.0) (2026-12-05)


### Features

* migrate tests to Testo, require PHP 8.2 ([#21](https://github.com/spiral/twig-bridge/issues/21)) ([4ded2d6](https://github.com/spiral/twig-bridge/commit/4ded2d6345b69c2f6865ec31e9fd8696895f52c2))
* **translator:** add Twig extension exposing the translator ([#11](https://github.com/spiral/twig-bridge/issues/11)) ([5d83acb](https://github.com/spiral/twig-bridge/commit/5d83acbc083a0871af450552365b658073cb7ef6))


### Bug Fixes

* **config:** throw ConfigException for an invalid extensions or processors entry ([#24](https://github.com/spiral/twig-bridge/issues/24)) ([d4811c1](https://github.com/spiral/twig-bridge/commit/d4811c16a2f153fdbe39242df5dcd62a2be4428a))
* **engine:** handle a disabled or non-TwigCache cache in reset() and withLoader() ([#22](https://github.com/spiral/twig-bridge/issues/22)) ([d197d03](https://github.com/spiral/twig-bridge/commit/d197d03b455e95bfd201dae77234cba1d8d41e82))
* load templates whose name contains a dot ([#27](https://github.com/spiral/twig-bridge/issues/27)) ([acf1a36](https://github.com/spiral/twig-bridge/commit/acf1a36174a911ff70a92987cac608eda8829395))
* **loader:** report a missing template to Twig as LoaderError ([#23](https://github.com/spiral/twig-bridge/issues/23)) ([d53354e](https://github.com/spiral/twig-bridge/commit/d53354e9c53ebc84289105dab0b53d151ce55cd0))


### Documentation

* refresh README and document extension-based autoescape ([#35](https://github.com/spiral/twig-bridge/issues/35)) ([a18a91b](https://github.com/spiral/twig-bridge/commit/a18a91b987cc9306a864eda1bbc1f941ffcc7cc2)), closes [#9](https://github.com/spiral/twig-bridge/issues/9)


### Code Refactoring

* add #[\Override] attributes for Psalm 7 ([#25](https://github.com/spiral/twig-bridge/issues/25)) ([6036b3b](https://github.com/spiral/twig-bridge/commit/6036b3b36d5e7e737cbd1fc78132a965f6921662))
