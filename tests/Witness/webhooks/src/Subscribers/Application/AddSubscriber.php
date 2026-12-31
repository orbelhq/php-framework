<?php

declare(strict_types=1);

namespace Market\Subscribers\Application;

use Market\Subscribers\Domain\Subscriber;
use Market\Subscribers\Domain\SubscriberId;
use Market\Subscribers\Domain\SubscriberRepository;
use Orbel\Application\Caller;

final readonly class AddSubscriber
{
    public function __construct(private SubscriberRepository $subscribers) {}

    public function run(Caller $caller, AddSubscriberInput $input): SubscriberView
    {
        $subscriber = Subscriber::add(SubscriberId::new(), $input->url);
        $this->subscribers->save($subscriber);

        return SubscriberView::of($subscriber);
    }
}
