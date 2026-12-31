<?php

declare(strict_types=1);

use Accounts\Notifications\Infrastructure\AlphaPush;
use Orbel\Notifications\Channel;

Channel::push(AlphaPush::class);
