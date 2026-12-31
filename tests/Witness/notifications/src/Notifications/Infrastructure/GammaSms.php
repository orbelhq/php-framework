<?php

declare(strict_types=1);

namespace Florist\Notifications\Infrastructure;

use Orbel\Config\Settings;
use Orbel\Http\Client\Http;
use Orbel\Notifications\SmsMessage;
use Orbel\Notifications\SmsProvider;
use Override;

final readonly class GammaSms implements SmsProvider
{
    private string $url;

    public function __construct(Settings $settings)
    {
        $this->url = $settings->text('GAMMA_SMS_URL');
    }

    #[Override]
    public function send(SmsMessage $sms): void
    {
        Http::post($this->url, ['to' => $sms->to, 'text' => $sms->text]);
    }
}
