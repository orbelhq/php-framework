<?php

declare(strict_types=1);

namespace Market\Subscribers\Domain;

interface SubscriberRepository
{
    public function get(SubscriberId $id): Subscriber;

    public function save(Subscriber $subscriber): void;
}
