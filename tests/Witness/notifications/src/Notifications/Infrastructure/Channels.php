<?php

declare(strict_types=1);

use Florist\Notifications\Infrastructure\AlphaSms;
use Florist\Notifications\Infrastructure\BetaSms;
use Florist\Notifications\Infrastructure\DeltaSms;
use Florist\Notifications\Infrastructure\GammaSms;
use Florist\Notifications\Infrastructure\MetaWhatsapp;
use Orbel\Notifications\Channel;

Channel::sms(AlphaSms::class, BetaSms::class)->failover()->forPrefix('+225');
Channel::sms(AlphaSms::class, BetaSms::class, GammaSms::class)->weights(3, 2, 1)->forPrefix('+226', '+2257');
Channel::sms(AlphaSms::class, BetaSms::class, GammaSms::class)->sticky()->forPrefix('+227');
Channel::sms(DeltaSms::class, AlphaSms::class)->failover()->forPrefix('+229');
Channel::sms(AlphaSms::class, BetaSms::class, GammaSms::class);
Channel::add('toWhatsapp', MetaWhatsapp::class);
