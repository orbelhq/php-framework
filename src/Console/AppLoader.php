<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\Foundation\Application;
use RuntimeException;

/**
 * Builds the project application the same way the HTTP entry point does.
 */
final readonly class AppLoader
{
    public function __construct(private string $basePath) {}

    public function load(): Application
    {
        $bootstrap = $this->basePath . '/bootstrap/app.php';
        if (!is_file($bootstrap)) {
            return Application::create($this->basePath);
        }

        $app = require $bootstrap;
        if (!$app instanceof Application) {
            throw new RuntimeException('bootstrap/app.php must return an Orbel\Foundation\Application.');
        }

        return $app;
    }
}
