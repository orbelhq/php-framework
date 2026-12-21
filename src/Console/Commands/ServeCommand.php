<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Console\ProcessRunner;
use Override;

/**
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ServeCommand implements Command
{
    public function __construct(private ProcessRunner $runner) {}

    #[Override]
    public function name(): string
    {
        return 'serve';
    }

    #[Override]
    public function description(): string
    {
        return 'Serve the API with PHP, without Docker (--host=127.0.0.1 --port=8000)';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $host = $arguments->options['host'] ?? '127.0.0.1';
        $port = $arguments->options['port'] ?? '8000';
        $address = sprintf('%s:%s', is_string($host) ? $host : '127.0.0.1', is_string($port) ? $port : '8000');
        $output->line(sprintf('Orbel API on http://%s (Ctrl+C to stop)', $address));

        return $this->runner->stream([PHP_BINARY, '-S', $address, '-t', 'public', 'public/index.php']);
    }
}
