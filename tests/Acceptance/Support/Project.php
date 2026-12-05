<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests\Acceptance\Support;

use Spiral\Boot\Bootloader\ConfigurationBootloader;
use Spiral\Boot\Environment;
use Spiral\Core\Container;
use Spiral\Core\ContainerScope;
use Spiral\Twig\Bootloader\TwigBootloader;

/**
 * A throwaway Spiral application in a temporary directory: config, views and locales written by the scenario,
 * runtime and cache kept inside the same directory.
 */
final class Project
{
    public readonly string $root;

    /** @var list<class-string> */
    private array $bootloaders = [ConfigurationBootloader::class, TwigBootloader::class];

    /** @var array<non-empty-string, mixed> */
    private array $env = ['DEBUG' => true];

    public function __construct()
    {
        $this->root = \str_replace('\\', '/', \sys_get_temp_dir()) . '/twig-bridge-acceptance/' . \bin2hex(\random_bytes(8));
        \mkdir($this->root . '/app/views', 0777, true);
        \mkdir($this->root . '/app/config', 0777, true);
    }

    public function view(string $path, string $code): self
    {
        $this->write('app/views/' . $path, $code);

        return $this;
    }

    /**
     * @param string $php Body of the config file after `<?php`, e.g. `return ['options' => []];`.
     */
    public function config(string $name, string $php): self
    {
        $this->write('app/config/' . $name . '.php', "<?php\n\ndeclare(strict_types=1);\n\n" . $php . "\n");

        return $this;
    }

    /**
     * @param array<string, string> $messages
     */
    public function locale(string $locale, string $domain, array $messages): self
    {
        $this->write(
            \sprintf('app/locale/%s/%s.php', $locale, $domain),
            "<?php\n\nreturn " . \var_export($messages, true) . ";\n",
        );

        return $this;
    }

    /**
     * @param list<class-string> $bootloaders Booted after the configuration bootloader and before TwigBootloader.
     */
    public function withBootloaders(string ...$bootloaders): self
    {
        $this->bootloaders = [ConfigurationBootloader::class, ...$bootloaders, TwigBootloader::class];

        return $this;
    }

    /**
     * @param array<non-empty-string, mixed> $env
     */
    public function withEnv(array $env): self
    {
        $this->env = $env + $this->env;

        return $this;
    }

    public function enableCache(): self
    {
        return $this->withEnv(['VIEW_CACHE' => true]);
    }

    public function path(string $relative): string
    {
        return $this->root . '/' . $relative;
    }

    public function cacheDirectory(): string
    {
        return $this->path('runtime/cache/views');
    }

    /**
     * @return list<string> Compiled templates currently in the view cache.
     */
    public function cachedFiles(): array
    {
        return \glob($this->cacheDirectory() . '/*.php') ?: [];
    }

    /**
     * Boots the application in this process and makes its container the current scope.
     */
    public function boot(): Container
    {
        $container = new Container();
        Kernel::create(
            directories: ['root' => $this->root, 'app' => $this->root . '/app'],
            handleErrors: false,
            container: $container,
        )->withBootloaders($this->bootloaders)->run(new Environment($this->env));

        (new \ReflectionClass(ContainerScope::class))->setStaticPropertyValue('container', $container);

        return $container;
    }

    /**
     * Renders a view in a fresh PHP process booted from the same project, so nothing compiled in this process
     * leaks into the result.
     *
     * @return array{int, string, string} Exit code, stdout, stderr.
     */
    public function renderInSubprocess(string $view, array $data = []): array
    {
        $this->write('bootloaders.json', \json_encode(['bootloaders' => $this->bootloaders, 'env' => $this->env]));

        $process = \proc_open(
            [\PHP_BINARY, __DIR__ . '/render.php', $this->root, $view],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        \fwrite($pipes[0], \json_encode($data));
        \fclose($pipes[0]);
        $stdout = \stream_get_contents($pipes[1]);
        $stderr = \stream_get_contents($pipes[2]);
        \fclose($pipes[1]);
        \fclose($pipes[2]);

        return [\proc_close($process), $stdout, $stderr];
    }

    public function remove(): void
    {
        (new \ReflectionClass(ContainerScope::class))->setStaticPropertyValue('container', null);

        if (!\is_dir($this->root)) {
            return;
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $item->isDir() ? \rmdir($item->getPathname()) : \unlink($item->getPathname());
        }
        \rmdir($this->root);
    }

    public static function fromDirectory(string $root): self
    {
        $project = (new \ReflectionClass(self::class))->newInstanceWithoutConstructor();
        $project->root = $root;
        $state = \json_decode(\file_get_contents($root . '/bootloaders.json'), true, flags: \JSON_THROW_ON_ERROR);
        $project->bootloaders = $state['bootloaders'];
        $project->env = $state['env'];

        return $project;
    }

    private function write(string $relative, string $content): void
    {
        $file = $this->path($relative);
        \is_dir(\dirname($file)) or \mkdir(\dirname($file), 0777, true);
        \file_put_contents($file, $content);
    }
}
