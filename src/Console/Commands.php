<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\Config\Settings;
use Orbel\Container\Project;
use Orbel\Routing\Router;
use RuntimeException;
use Throwable;

/** @internal */
final readonly class Commands
{
    public function __construct(private Settings $settings, private Project $project) {}

    /** @return int the exit code: 0 done, 1 refused, 2 unknown word */
    public function run(string $word): int
    {
        if ($word !== 'serve') {
            return self::refuse("The program does not know \"{$word}\". It accepts: serve (L3).", 2);
        }

        try {
            $this->serve();
        } catch (Throwable $error) {
            return self::refuse($error->getMessage(), 1);
        }
    }

    /** The server takes the place of this process, so that it receives the order to stop. */
    private function serve(): never
    {
        $this->settings->check();
        new Router($this->project->routes(), $this->settings->isLocal());

        $kernel = dirname(__DIR__, 2);

        // Nothing stands in front of the machine of a developer, so nobody needs a notice.
        pcntl_exec(PHP_BINARY, ['run', '--config', "{$kernel}/Caddyfile", '--adapter', 'caddyfile'], [
            ...getenv(),
            'ORBEL_KERNEL' => $kernel,
            'ORBEL_PROJECT' => $this->project->root,
            'PORT' => (string) $this->settings->port(),
            'SHUTDOWN_DELAY' => $this->settings->isLocal() ? '0s' : '5s',
        ]);

        throw new RuntimeException('The server does not start. Run this command with frankenphp php-cli (L3).');
    }

    private static function refuse(string $sentence, int $code): int
    {
        file_put_contents('php://stderr', "{$sentence}\n");

        return $code;
    }
}
