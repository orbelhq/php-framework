<?php

declare(strict_types=1);

namespace Errands\Calls\Domain\Events;

use Errands\Calls\Domain\CallId;

final readonly class CallRequestedWithMoreTime
{
    public function __construct(public CallId $callId, public string $url) {}
}
