<?php

/**
 * Boots a kernel from the Spiral components alone and renders a Twig view with an include, with the view cache off
 * and on. CI runs it after removing spiral/framework, which would otherwise replace every component and hide a
 * missing one.
 *
 * Usage: php render-without-framework.php with-translator|without-translator
 * The argument states whether spiral/translator is installed; `with-translator` also binds a translator and renders
 * `trans` and `locale()`.
 */

declare(strict_types=1);

namespace Spiral\Twig\Tests\Smoke;

use Spiral\Boot\AbstractKernel;
use Spiral\Boot\Bootloader\ConfigurationBootloader;
use Spiral\Boot\Environment;
use Spiral\Core\Container;
use Spiral\Translator\TranslatorInterface;
use Spiral\Twig\Bootloader\TwigBootloader;
use Spiral\Views\ViewsInterface;

require __DIR__ . '/../../vendor/autoload.php';

final class ComponentsKernel extends AbstractKernel
{
    protected const LOAD = [ConfigurationBootloader::class, TwigBootloader::class];

    protected function bootstrap(): void {}

    protected function mapDirectories(array $directories): array
    {
        return $directories + [
            'runtime' => $directories['root'] . '/runtime/',
            'cache' => $directories['root'] . '/runtime/cache/',
            'config' => $directories['app'] . '/config/',
        ];
    }
}

function fail(string $message): never
{
    \fwrite(\STDERR, $message . "\n");
    exit(1);
}

$mode = $argv[1] ?? '';
if (!\in_array($mode, ['with-translator', 'without-translator'], true)) {
    fail('Usage: php render-without-framework.php with-translator|without-translator');
}
$withTranslator = $mode === 'with-translator';

if (\class_exists(\Spiral\Framework\Kernel::class)) {
    fail('spiral/framework is installed: remove it to check the components alone.');
}
if (\interface_exists(TranslatorInterface::class) !== $withTranslator) {
    fail(\sprintf('spiral/translator is %s, but the run expects it %s.', $withTranslator ? 'missing' : 'installed', $withTranslator ? 'installed' : 'removed'));
}

$root = \str_replace('\\', '/', \sys_get_temp_dir()) . '/twig-bridge-smoke-' . \bin2hex(\random_bytes(4));
\mkdir($root . '/app/views', 0777, true);
\register_shutdown_function(static function () use ($root): void {
    $items = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
        \RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($items as $item) {
        $item->isDir() ? \rmdir($item->getPathname()) : \unlink($item->getPathname());
    }
    \rmdir($root);
});

\file_put_contents($root . '/app/views/greeting.twig', 'Hello, {{ name }}');
$page = '{% include "greeting" %}!';
$expected = 'Hello, Twig!';
if ($withTranslator) {
    require __DIR__ . '/StubTranslator.php';
    $page .= ' {{ "hi"|trans }} {{ trans("bye {n}", {n: 7}, "admin", "ru") }} {{ locale() }}';
    $expected .= ' HI BYE 7@admin:ru xy';
}
\file_put_contents($root . '/app/views/page.twig', $page);

// The cached run goes first: once this process has declared a template class, Twig no longer writes its cache file.
foreach ([true, false] as $viewCache) {
    $container = new Container();
    if ($withTranslator) {
        $container->bindSingleton(TranslatorInterface::class, new StubTranslator());
    }

    ComponentsKernel::create(
        directories: ['root' => $root, 'app' => $root . '/app'],
        handleErrors: false,
        container: $container,
    )->run(new Environment(['DEBUG' => true, 'VIEW_CACHE' => $viewCache]));

    $output = $container->get(ViewsInterface::class)->render('page', ['name' => 'Twig']);
    if ($output !== $expected) {
        fail(\sprintf('Unexpected output with the view cache %s: %s', $viewCache ? 'on' : 'off', \var_export($output, true)));
    }
    if ($viewCache && \glob($root . '/runtime/cache/views/*.php') === []) {
        fail('The view cache is on, but no compiled template was written.');
    }
}

echo "Rendered without spiral/framework ({$mode}, view cache off and on): {$expected}\n";
