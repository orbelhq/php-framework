<?php

declare(strict_types=1);

namespace App\Subscribers\Application;

use Orbel\Application\Caller;
use Orbel\Domain\ListOf;
use Orbel\Http\Webhooks\WebhookTarget;

interface SubscriberQueries
{
    /** @return list<WebhookTarget> */
    #[ListOf(WebhookTarget::class)]
    public function listTargets(Caller $caller): array;
}
