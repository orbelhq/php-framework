<?php

declare(strict_types=1);

namespace App\Subscribers\Application;

use App\Subscribers\Domain\OrderId;
use Orbel\Application\Caller;
use Orbel\Http\Webhooks\Webhooks;

final readonly class NotifySubscribers
{
    public function __construct(private SubscriberQueries $subscribers, private Webhooks $webhooks) {}

    public function run(Caller $caller, OrderId $orderId): void
    {
        $targets = $this->subscribers->listTargets($caller);
        $this->webhooks->send($targets, 'order.placed', ['orderId' => $orderId->value]);
    }
}
