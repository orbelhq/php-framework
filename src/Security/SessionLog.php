<?php

declare(strict_types=1);

namespace Orbel\Security;

use Orbel\Application\Caller;
use Orbel\Observability\Log;

/** @internal */
final class SessionLog
{
    public static function ended(Caller $caller): void
    {
        Log::info('authn_token_revoked', 'A session was ended', [
            'user.id' => $caller->id,
            'client.address' => $caller->address,
        ]);
    }
}
