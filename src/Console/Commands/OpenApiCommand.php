<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Foundation\ApiDocs;
use Orbel\Foundation\AppLoader;
use Override;
use RuntimeException;

/**
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class OpenApiCommand implements Command
{
    public function __construct(private AppLoader $loader) {}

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
        $document = json_encode(new ApiDocs($this->loader->load())->document(), $flags);
        $file = $arguments->options['output'] ?? null;

        if (!is_string($file)) {
            $output->line($document);

            return 0;
        }

        if (@file_put_contents($file, $document . PHP_EOL) === false) {
            throw new RuntimeException(sprintf('Cannot write "%s".', $file));
        }

        $output->result($arguments, ['written' => $file], 'Written: ' . $file);

        return 0;
    }
}
