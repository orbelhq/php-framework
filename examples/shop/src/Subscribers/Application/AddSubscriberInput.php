<?php

declare(strict_types=1);

namespace App\Subscribers\Application;

use App\Subscribers\Domain\WebhookAddress;
use Orbel\Validation\Example;

final class AddSubscriberInput
{
    #[Example('https://partner.example.com/webhooks')]
    public WebhookAddress $url;
}
