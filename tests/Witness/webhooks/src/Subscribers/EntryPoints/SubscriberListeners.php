<?php

declare(strict_types=1);

use Market\Subscribers\Application\StopSubscriber;
use Orbel\Jobs\Listen;

Listen::to('WebhookGone', StopSubscriber::class);
