<?php

declare(strict_types=1);

namespace RequestOrder\Checkpoints\EntryPoints;

use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Server\IncomingRequest;
use Orbel\Http\Server\Middleware;
use Orbel\Http\Server\Next;
use Override;
use RuntimeException;

final readonly class MiddlewareThatFailsAfter implements Middleware
{
    #[Override]
    public function handle(IncomingRequest $request, Next $next): OutgoingResponse
    {
        $next->handle($request);

        throw new RuntimeException('The middleware is broken.');
    }
}
