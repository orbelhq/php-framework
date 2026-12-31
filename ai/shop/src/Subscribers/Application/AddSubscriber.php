<?php

declare(strict_types=1);

namespace App\Subscribers\Application;

use App\Subscribers\Domain\Subscriber;
use App\Subscribers\Domain\SubscriberId;
use App\Subscribers\Domain\SubscriberRepository;
use Orbel\Application\Caller;
use Orbel\Http\Webhooks\Webhooks;
use Orbel\Http\Webhooks\WebhookTarget;

final readonly class AddSubscriber
{
    public function __construct(private SubscriberRepository $subscribers, private Webhooks $webhooks) {}

    public function run(Caller $caller, AddSubscriberInput $input): SubscriberView
    {
        $subscriber = Subscriber::add(SubscriberId::new(), $input->url);
        $this->subscribers->save($subscriber);
        $target = new WebhookTarget($subscriber->id->value, $subscriber->url->value, $subscriber->secretNumber);

        return new SubscriberView($subscriber->id, $this->webhooks->secretFor($target));
    }
}
