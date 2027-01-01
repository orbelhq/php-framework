<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Limits;

use Orbel\Application\Caller;
use Orbel\Http\Message\Problem;
use Orbel\Http\Server\RefusalLog;
use Orbel\Security\Limits\Quota;

/** @internal */
final class ExceededQuota
{
    /** @param string $address the one of the route */
    public static function refuse(Quota $quota, Caller $caller, string $address): void
    {
        if ($quota->isExceeded()) {
            RefusalLog::tooMany($caller, $address);

            throw Problem::tooMany(
                'too_many_requests',
                'Too many requests. Wait, then try again.',
                $quota->secondsLeft,
            );
        }
    }
}
