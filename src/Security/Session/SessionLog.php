<?php

declare(strict_types=1);

namespace Orbel\Security\Session;

use Orbel\Application\Caller;
use Orbel\Observability\Log;

/** @internal */
final class SessionLog
{
    public static function opened(string $userId, Caller $caller): void
    {
        $fields = ['user.id' => $userId, 'client.address' => $caller->address];
        Log::info('authn_login_success', 'A user signed in', $fields);
        Log::info('authn_token_created', 'A session was opened', $fields);
    }

    /** @param string $userId the one who gave the first proof */
    public static function refused(string $userId, Caller $caller): void
    {
        $fields = ['user.id' => $userId, 'client.address' => $caller->address];
        Log::warn('authn_login_fail', 'A second proof was refused', $fields);
    }

    public static function passwordChanged(string $userId, Caller $caller): void
    {
        Log::info('authn_password_change', 'A user chose a new password', [
            'user.id' => $userId,
            'client.address' => $caller->address,
        ]);
    }

    public static function ended(Caller $caller): void
    {
        Log::info('authn_token_revoked', 'A session was ended', [
            'user.id' => $caller->id,
            'client.address' => $caller->address,
        ]);
    }
}
