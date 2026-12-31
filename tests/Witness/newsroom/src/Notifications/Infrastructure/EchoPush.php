<?php

declare(strict_types=1);

namespace Newsroom\Notifications\Infrastructure;

use Orbel\Config\Settings;
use Orbel\Http\Client\Http;
use Orbel\Notifications\PushMessage;
use Orbel\Notifications\PushProvider;
use Override;

final readonly class EchoPush implements PushProvider
{
    private string $url;

    public function __construct(Settings $settings)
    {
        $this->url = $settings->text('ECHO_PUSH_URL');
    }

    #[Override]
    public function send(PushMessage $push): void
    {
        Http::post($this->url, ['to' => $push->to, 'title' => $push->title, 'text' => $push->text]);
    }
}
