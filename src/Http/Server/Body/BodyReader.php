<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Body;

use Closure;
use Orbel\Application\Caller;
use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Request;

/** @internal */
interface BodyReader
{
    /** What the whole body can have. */
    public int $maxBytes { get; }

    /**
     * Only a few large bodies are served at once.
     *
     * @template T
     * @param Closure(): T $work reads the body, then uses it
     * @return T
     * @throws Problem
     */
    public function inTurn(Request $request, Caller $caller, Closure $work): mixed;

    public function read(Request $request): ReceivedBody;
}
