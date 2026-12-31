<?php

declare(strict_types=1);

namespace Florist\Notifications\Infrastructure;

use Florist\Notifications\Application\WhatsappMessage;
use Orbel\Config\Settings;
use Orbel\Http\Client\Http;

final readonly class MetaWhatsapp
{
    private string $url;

    public function __construct(Settings $settings)
    {
        $this->url = $settings->text('META_WHATSAPP_URL');
    }

    public function send(WhatsappMessage $message): void
    {
        Http::post($this->url, ['to' => $message->to, 'text' => $message->text]);
    }
}
