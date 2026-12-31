<?php

declare(strict_types=1);

use Newsroom\Notifications\Infrastructure\EchoPush;
use Orbel\Notifications\Channel;

Channel::push(EchoPush::class);
