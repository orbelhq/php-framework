<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

/** Recognizes who calls in another way than a session, such as a badge: `->accepts(BadgeCallers::class)`. */
interface Callers
{
    /** @return ?string null when this request proves nobody */
    public function findUserId(IncomingRequest $request): ?string;
}
