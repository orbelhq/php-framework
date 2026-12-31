<?php

declare(strict_types=1);

namespace Orbel\Tests\Notifications\Bakery;

use Orbel\Notifications\SmsMessage;
use Orbel\Notifications\SmsProvider;
use Override;

final class AlphaSms implements SmsProvider
{
    /** @var list<SmsMessage> */
    public private(set) array $sent = [];

    #[Override]
    public function send(SmsMessage $sms): void
    {
        $this->sent[] = $sms;
    }
}
