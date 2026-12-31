<?php

declare(strict_types=1);

namespace Market\Subscribers\Application;

use Market\Subscribers\Domain\SubscriberId;
use Market\Subscribers\Domain\SubscriberRepository;
use Orbel\Application\Caller;

final readonly class RenewSecret
{
    public function __construct(private SubscriberRepository $subscribers) {}

    public function run(Caller $caller, SubscriberId $subscriberId): void
    {
        $subscriber = $this->subscribers->get($subscriberId);
        $subscriber->renewSecret();
        $this->subscribers->save($subscriber);
    }
}
