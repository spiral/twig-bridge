# Changelog

## [2.1.1](https://github.com/spiral/twig-bridge/compare/v2.1.0...v2.1.1) (2026-12-06)


### Bug Fixes

* **exception:** build SyntaxException from a SyntaxError without a source context ([#43](https://github.com/spiral/twig-bridge/issues/43)) ([3cba8b9](https://github.com/spiral/twig-bridge/commit/3cba8b9136a4f5883f6d48272442c77fa8c77d51))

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
