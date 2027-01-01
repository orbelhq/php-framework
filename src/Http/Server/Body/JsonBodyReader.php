<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Body;

use Closure;
use Orbel\Application\Caller;
use Orbel\Http\Message\Body;
use Orbel\Http\Message\Request;
use Orbel\Security\Limits\PartitionKey;
use Override;

/** @internal */
final readonly class JsonBodyReader implements BodyReader
{
    public function __construct(
        #[Override]
        public int $maxBytes,
    ) {}

    #[Override]
    public function inTurn(Request $request, Caller $caller, Closure $work): mixed
    {
        return new LargeBodies(PartitionKey::caller($caller))->run($request, $this->maxBytes, $work);
    }

    #[Override]
    public function read(Request $request): ReceivedBody
    {
        return new ReceivedBody(
            Body::read($request, $this->maxBytes),
            $request->body->pieces($this->maxBytes),
        );
    }
}
