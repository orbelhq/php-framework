<?php

declare(strict_types=1);

namespace RequestOrder\Checkpoints\EntryPoints;

use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Server\IncomingRequest;
use Orbel\Http\Server\Middleware;
use Orbel\Http\Server\Next;
use Override;
use RequestOrder\Checkpoints\Application\Checkpoint;

final readonly class OuterMiddleware implements Middleware
{
    #[Override]
    public function handle(IncomingRequest $request, Next $next): OutgoingResponse
    {
        Checkpoint::pass('OuterMiddleware before', [
            'checkpoint.caller' => $request->caller->id,
            'checkpoint.route' => $request->route,
        ]);
        $response = $next->handle($request);
        Checkpoint::pass("OuterMiddleware after {$response->status}");

        return $response->withHeader('X-OuterMiddleware', 'seen');
    }
}
