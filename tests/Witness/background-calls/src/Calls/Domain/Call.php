<?php

declare(strict_types=1);

namespace Errands\Calls\Domain;

use Errands\Calls\Domain\Events\CallRequested;
use Errands\Calls\Domain\Events\CallRequestedWithMoreTime;
use Orbel\Domain\AggregateRoot;

final class Call extends AggregateRoot
{
    private function __construct(public readonly CallId $id) {}

    public static function request(RequestedCall $asked): self
    {
        $call = new self(CallId::new());
        $call->record(new CallRequested(
            $call->id,
            $asked->method,
            $asked->url,
            $asked->nextUrl,
            $asked->idempotencyKey,
            $asked->keepsEachAnswer,
        ));

        return $call;
    }

    public static function requestWithMoreTime(string $url): self
    {
        $call = new self(CallId::new());
        $call->record(new CallRequestedWithMoreTime($call->id, $url));

        return $call;
    }
}
