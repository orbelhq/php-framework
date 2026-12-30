<?php

declare(strict_types=1);

namespace ScatteredMiddlewares\Windows\EntryPoints;

use Orbel\Http\Message\Response;
use Orbel\Http\Server\IncomingRequest;
use Orbel\Http\Server\Middleware;
use Orbel\Http\Server\Next;
use Override;

final readonly class WindowMiddleware implements Middleware
{
    #[Override]
    public function handle(IncomingRequest $request, Next $next): Response
    {
        return $next->handle($request);
    }
}
