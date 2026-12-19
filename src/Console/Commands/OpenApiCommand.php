<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Config\Config;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Foundation\AppLoader;
use Orbel\Routing\OpenApi;
use RuntimeException;

final readonly class OpenApiCommand implements Command
{
    public function __construct(private AppLoader $loader) {}

    public function name(): string
    {
        return 'openapi';
    }

    public function description(): string
    {
        return 'Print the OpenAPI 3.1 document of the routes, or write it with --output=file';
    }

    public function run(Arguments $arguments, Output $output): int
    {
        $app = $this->loader->load();
        $container = $app->container();
        $config = $container->has(Config::class) ? $container->make(Config::class) : new Config([]);
        $openApi = new OpenApi($config->string('app.name', 'Orbel API'), $config->string('app.version', '1.0.0'));
        $flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;
        $document = json_encode($openApi->document($app->router()->routes()), $flags);
        $file = $arguments->options['output'] ?? null;

        if (!is_string($file)) {
            $output->line($document);

            return 0;
        }

        if (file_put_contents($file, $document . PHP_EOL) === false) {
            throw new RuntimeException(sprintf('Cannot write "%s".', $file));
        }

        $arguments->json() ? $output->json(['written' => $file]) : $output->line('Written: ' . $file);

        return 0;
    }
}
