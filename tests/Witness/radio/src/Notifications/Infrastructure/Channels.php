<?php

declare(strict_types=1);

use Orbel\Notifications\Channel;
use Radio\Notifications\Infrastructure\EchoPush;

Channel::push(EchoPush::class);
