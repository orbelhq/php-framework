<?php

declare(strict_types=1);

namespace Market\Subscribers\Application;

use Market\Subscribers\Domain\SubscriberId;
use Market\Subscribers\Domain\SubscriberRepository;
use Orbel\Application\Caller;

final readonly class StopSubscriber
{
    public function __construct(private SubscriberRepository $subscribers) {}

    public function run(Caller $caller, SubscriberId $targetId): void
    {
        $subscriber = $this->subscribers->get($targetId);
        $subscriber->stop();
        $this->subscribers->save($subscriber);
    }
}
