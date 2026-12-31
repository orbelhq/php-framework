<?php

declare(strict_types=1);

namespace Market\Subscribers\Application;

use Market\Subscribers\Domain\SubscriberId;
use Market\Subscribers\Domain\SubscriberRepository;
use Orbel\Application\Caller;
use Orbel\Http\Webhooks\Webhooks;
use Orbel\Http\Webhooks\WebhookTarget;

final readonly class ShowSecret
{
    public function __construct(private SubscriberRepository $subscribers, private Webhooks $webhooks) {}

    public function run(Caller $caller, SubscriberId $subscriberId): SecretView
    {
        $subscriber = $this->subscribers->get($subscriberId);
        $target = new WebhookTarget($subscriber->id->value, $subscriber->url, $subscriber->secretNumber);

        return new SecretView($this->webhooks->secretFor($target));
    }
}
