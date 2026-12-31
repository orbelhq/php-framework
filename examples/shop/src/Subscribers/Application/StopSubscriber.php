<?php

declare(strict_types=1);

namespace App\Subscribers\Application;

use App\Subscribers\Domain\SubscriberId;
use App\Subscribers\Domain\SubscriberRepository;
use Orbel\Application\Caller;

final readonly class StopSubscriber
{
    public function __construct(private SubscriberRepository $subscribers) {}

    public function run(Caller $caller, SubscriberId $targetId): void
    {
        $subscriber = $this->subscribers->getAny($targetId);
        $subscriber->stop();
        $this->subscribers->save($subscriber);
    }
}
