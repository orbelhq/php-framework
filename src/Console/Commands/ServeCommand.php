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
        $host = self::option($arguments, 'host', '127.0.0.1');
        $address = sprintf('%s:%s', $host, self::option($arguments, 'port', '8000'));
        $output->line(sprintf('Orbel API on http://%s (Ctrl+C to stop)', $address));

        return $this->runner->stream([PHP_BINARY, '-S', $address, '-t', 'public', 'public/index.php']);
    }

    /**
     * The value of `--name=value`, or the default when the option is missing or has no value.
     */
    private static function option(Arguments $arguments, string $name, string $default): string
    {
        $value = $arguments->options[$name] ?? $default;

        return is_string($value) ? $value : $default;
    }
}
