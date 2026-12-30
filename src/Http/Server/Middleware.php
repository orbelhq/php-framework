<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Orbel\Http\Message\OutgoingResponse;

/** Measures, notes, or adds a header around a route: `->middleware(CountDownloads::class)`. A `Guard` refuses. */
interface Middleware
{
    public function handle(IncomingRequest $request, Next $next): OutgoingResponse;
}
