<?php

declare(strict_types=1);

namespace App\Subscribers\Domain;

interface SubscriberRepository
{
    public function getAny(SubscriberId $id): Subscriber;

    public function save(Subscriber $subscriber): void;
}
