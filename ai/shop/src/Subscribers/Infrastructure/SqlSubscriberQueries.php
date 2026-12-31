<?php

declare(strict_types=1);

namespace App\Subscribers\Infrastructure;

use App\Subscribers\Application\SubscriberQueries;
use Orbel\Application\Caller;
use Orbel\Http\Webhooks\WebhookTarget;
use Orbel\Persistence\Reads;
use Override;

final readonly class SqlSubscriberQueries implements SubscriberQueries
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function listTargets(Caller $caller): array
    {
        return $this->reads->list(WebhookTarget::class, 'FROM subscribers WHERE is_active = ?', true);
    }
}
