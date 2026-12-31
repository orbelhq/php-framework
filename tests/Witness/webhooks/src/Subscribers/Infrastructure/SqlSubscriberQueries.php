<?php

declare(strict_types=1);

namespace Market\Subscribers\Infrastructure;

use Market\Subscribers\Application\SubscriberQueries;
use Market\Subscribers\Application\SubscriberView;
use Market\Subscribers\Domain\SubscriberId;
use Orbel\Application\Caller;
use Orbel\Http\Webhooks\WebhookTarget;
use Orbel\Persistence\Reads;
use Override;

final readonly class SqlSubscriberQueries implements SubscriberQueries
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function getSubscriber(Caller $caller, SubscriberId $subscriberId): SubscriberView
    {
        return $this->reads->get(SubscriberView::class, 'FROM subscribers WHERE id = ?', $subscriberId);
    }

    #[Override]
    public function listTargets(Caller $caller): array
    {
        return $this->reads->list(WebhookTarget::class, 'FROM subscribers WHERE is_active = ?', true);
    }
}
