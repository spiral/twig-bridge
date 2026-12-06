<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * Every symbol `src/` uses must come from a package listed in `require`. The framework replaces every component, so
 * with it installed every symbol resolves to the framework: the CI job removes it first.
 */
if (\is_dir(__DIR__ . '/../../vendor/spiral/framework')) {
    \fwrite(\STDERR, "spiral/framework is installed: remove it to check the components alone (see the `components` CI job).\n");
    exit(1);
}
// The optional translator symbols must resolve to their package for the path-scoped ignore below to apply.
if (!\is_dir(__DIR__ . '/../../vendor/spiral/translator')) {
    \fwrite(\STDERR, "spiral/translator is not installed: require it as a dev dependency first (see the `components` CI job).\n");
    exit(1);
}

$src = __DIR__ . '/../../src';

$config = (new Configuration())
    ->disableComposerAutoloadPathScan()
    ->addPathToScan($src, isDev: false)
    // spiral/translator is optional (`suggest`): these files use it only when a translator is bound in the container.
    ->ignoreErrorsOnPackageAndPaths(
        'spiral/translator',
        [$src . '/Extension/TranslatorExtension.php', $src . '/Bootloader/TwigBootloader.php'],
        [ErrorType::DEV_DEPENDENCY_IN_PROD],
    );

if (\PHP_VERSION_ID < 80300) {
    // Built into PHP 8.3+; on older PHP the attribute is never instantiated, so its class is absent. An ignore that
    // never applies is reported as an error, hence the version check.
    $config->ignoreUnknownClasses(['Override']);
}

return $config;
