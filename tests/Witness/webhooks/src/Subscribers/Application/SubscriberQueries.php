<?php

declare(strict_types=1);

namespace Market\Subscribers\Application;

use Market\Subscribers\Domain\SubscriberId;
use Orbel\Application\Caller;
use Orbel\Http\Webhooks\WebhookTarget;

interface SubscriberQueries
{
    public function getSubscriber(Caller $caller, SubscriberId $subscriberId): SubscriberView;

    /** @return list<WebhookTarget> */
    public function listTargets(Caller $caller): array;
}
