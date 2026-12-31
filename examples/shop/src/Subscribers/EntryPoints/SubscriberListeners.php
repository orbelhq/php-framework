<?php

declare(strict_types=1);

use App\Subscribers\Application\NotifySubscribers;
use App\Subscribers\Application\StopSubscriber;
use Orbel\Jobs\Listen;

Listen::to('OrderPlaced', NotifySubscribers::class);
Listen::to('WebhookGone', StopSubscriber::class);
