<?php

/**
 * Renders one view of a generated project: `php render.php <project-root> <view>`, view data as JSON on stdin.
 * Prints the output; on failure prints `<exception class>: <message>` to stderr and exits with 1.
 */

declare(strict_types=1);

use Spiral\Twig\Tests\Acceptance\Support\Project;
use Spiral\Views\ViewsInterface;

require __DIR__ . '/../../../vendor/autoload.php';

[, $root, $view] = $argv;

try {
    $data = \json_decode(\stream_get_contents(\STDIN) ?: '[]', true, flags: \JSON_THROW_ON_ERROR);
    echo Project::fromDirectory($root)->boot()->get(ViewsInterface::class)->render($view, $data);
} catch (\Throwable $e) {
    \fwrite(\STDERR, $e::class . ': ' . $e->getMessage());
    exit(1);
}
