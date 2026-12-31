<?php

declare(strict_types=1);

namespace Orbel\Tests\Notifications\Bakery;

use Orbel\Notifications\PushMessage;
use Orbel\Notifications\PushProvider;
use Override;

final class BetaPush implements PushProvider
{
    /** @var list<PushMessage> */
    public private(set) array $sent = [];

    #[Override]
    public function send(PushMessage $push): void
    {
        $this->sent[] = $push;
    }
}
