<?php

declare(strict_types=1);

namespace RequestOrder\Checkpoints\EntryPoints;

use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Server\IncomingRequest;
use Orbel\Http\Server\Middleware;
use Orbel\Http\Server\Next;
use Override;
use RequestOrder\Checkpoints\Application\Checkpoint;

final readonly class RouteMiddleware implements Middleware
{
    #[Override]
    public function handle(IncomingRequest $request, Next $next): OutgoingResponse
    {
        Checkpoint::pass('RouteMiddleware before');
        $response = $next->handle($request);
        Checkpoint::pass("RouteMiddleware after {$response->status}");

        return $response->withHeader('X-RouteMiddleware', 'seen');
    }
}
