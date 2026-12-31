<?php

declare(strict_types=1);

use Newsroom\News\Application\NewsNotification;
use Orbel\Jobs\Listen;

Listen::to('NewsPublished', NewsNotification::class);
