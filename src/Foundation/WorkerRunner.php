<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7Server\ServerRequestCreator;
use Orbel\Http\RequestLog;
use Orbel\Http\ResponseEmitter;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

/**
 * Serves requests in FrankenPHP worker mode, or a single request under any other SAPI. A worker restarts
 * after `MAX_REQUESTS` requests (0, the default, for never). In debug, each request is logged.
 */
final readonly class WorkerRunner
{
    public function __construct(
        private Application $app,
        private ResponseEmitter $emitter = new ResponseEmitter(),
        private ?int $maxRequests = null,
    ) {}

    public function run(): void
    {
        if ($this->app->debug()) {
            $this->app->log(new RequestLog($this->app->container()->make(LoggerInterface::class)));
        }

        $handle = function (): void {
            $this->emitter->emit($this->app->handle($this->createRequest()));
        };

        if (!function_exists('frankenphp_handle_request')) {
            $handle();

            return;
        }

        $max = $this->maxRequests ?? self::maxRequests();

        for ($served = 0; $max === 0 || $served < $max; ++$served) {
            $keepRunning = frankenphp_handle_request($handle);
            gc_collect_cycles();

            if (!$keepRunning) {
                return;
            }
        }
    }

    private static function maxRequests(): int
    {
        $value = $_SERVER['MAX_REQUESTS'] ?? 0;

        return is_numeric($value) ? (int) $value : 0;
    }

    private function createRequest(): ServerRequestInterface
    {
        $factory = new Psr17Factory();

        return (new ServerRequestCreator($factory, $factory, $factory, $factory))->fromGlobals();
    }
}
