<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Filesystem\Files;
use Orbel\Foundation\Application;
use Orbel\Foundation\Wiring;
use Override;

/**
 * `orbel openapi`: the OpenAPI 3.1 document of the routes, printed or written in a file.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class OpenApiCommand implements Command
{
    public function __construct(private string $basePath) {}

    #[Override]
    public function name(): string
    {
        return 'openapi';
    }

    #[Override]
    public function description(): string
    {
        return 'Print the OpenAPI 3.1 document of the routes, or write it with --output=file';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;
        $document = json_encode(new Wiring(Application::open($this->basePath))->documentation()->document(), $flags);
        $file = $arguments->options['output'] ?? null;

        if (!is_string($file)) {
            $output->line($document);

            return 0;
        }

        Files::write($file, $document . PHP_EOL);
        $output->result($arguments, ['written' => $file], 'Written: ' . $file);

        return 0;
    }
}
