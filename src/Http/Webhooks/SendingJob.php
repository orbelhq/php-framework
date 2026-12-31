<?php

declare(strict_types=1);

namespace Orbel\Http\Webhooks;

use Orbel\Jobs\DeclaredJob;

/** @internal */
final class SendingJob extends DeclaredJob
{
    private const string EVENT = 'webhook';

    public static function declared(): self
    {
        return new self(self::EVENT, SendWebhook::class, 'Webhooks')->outsideTransaction();
    }
}
