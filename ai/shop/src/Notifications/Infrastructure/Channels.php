<?php

declare(strict_types=1);

use App\Notifications\Infrastructure\MtnSms;
use App\Notifications\Infrastructure\OrangeSms;
use App\Notifications\Infrastructure\TwilioSms;
use Orbel\Notifications\Channel;

Channel::sms(TwilioSms::class)->forPrefix('+33');
Channel::sms(OrangeSms::class, MtnSms::class);
