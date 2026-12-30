<?php

declare(strict_types=1);

namespace RequestOrder\Checkpoints\EntryPoints;

use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Server\IncomingRequest;
use Orbel\Http\Server\Middleware;
use Orbel\Http\Server\Next;
use Override;
use RequestOrder\Checkpoints\Application\Checkpoint;

/** A project cannot make an answer, so it continues. */
final readonly class StoppingMiddleware implements Middleware
{
    #[Override]
    public function handle(IncomingRequest $request, Next $next): OutgoingResponse
    {
        Checkpoint::pass('StoppingMiddleware');

        return $next->handle($request);
    }
}
