<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests\Acceptance;

use Spiral\Core\Container;
use Spiral\Twig\Tests\Acceptance\Support\Project;
use Spiral\Views\ViewsInterface;
use Testo\Lifecycle\AfterTest;
use Testo\Lifecycle\BeforeTest;

/**
 * Each scenario gets its own project in a temporary directory and talks to the bridge only through
 * the Spiral application: `ViewsInterface`, configuration files, environment and bootloaders.
 */
abstract class AcceptanceCase
{
    protected Project $project;
    private ?Container $container = null;

    #[BeforeTest]
    protected function createProject(): void
    {
        $this->project = new Project();
    }

    #[AfterTest]
    protected function removeProject(): void
    {
        $this->container = null;
        $this->project->remove();
    }

    protected function container(): Container
    {
        return $this->container ??= $this->project->boot();
    }

    protected function views(): ViewsInterface
    {
        return $this->container()->get(ViewsInterface::class);
    }

    protected function render(string $view, array $data = []): string
    {
        return $this->views()->render($view, $data);
    }
}
