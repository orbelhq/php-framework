<?php

declare(strict_types=1);

use Orbel\Jobs\Listen;
use Radio\News\Application\NewsNotification;

Listen::to('NewsPublished', NewsNotification::class);
