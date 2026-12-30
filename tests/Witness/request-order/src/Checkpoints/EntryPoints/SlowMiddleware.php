<?php

declare(strict_types=1);

namespace RequestOrder\Checkpoints\EntryPoints;

use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Server\IncomingRequest;
use Orbel\Http\Server\Middleware;
use Orbel\Http\Server\Next;
use Override;

final readonly class SlowMiddleware implements Middleware
{
    private const int WAIT = 300_000;

    #[Override]
    public function handle(IncomingRequest $request, Next $next): OutgoingResponse
    {
        usleep(self::WAIT);
        $response = $next->handle($request);
        usleep(self::WAIT);

        return $response;
    }
}
