<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7Server\ServerRequestCreator;
use Orbel\Http\ResponseEmitter;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Serves requests in FrankenPHP worker mode, or a single request under any other SAPI.
 */
final readonly class WorkerRunner
{
    public function __construct(
        private Application $app,
        private ResponseEmitter $emitter = new ResponseEmitter(),
        private int $maxRequests = 0,
    ) {}

    public function run(): void
    {
        $handle = function (): void {
            $this->emitter->emit($this->app->handle($this->createRequest()));
        };

        if (!function_exists('frankenphp_handle_request')) {
            $handle();

            return;
        }

        for ($served = 0; $this->maxRequests === 0 || $served < $this->maxRequests; ++$served) {
            $keepRunning = frankenphp_handle_request($handle);
            gc_collect_cycles();

            if (!$keepRunning) {
                return;
            }
        }
    }

    private function createRequest(): ServerRequestInterface
    {
        $factory = new Psr17Factory();

        return (new ServerRequestCreator($factory, $factory, $factory, $factory))->fromGlobals();
    }
}
