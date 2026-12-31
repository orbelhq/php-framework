<?php

declare(strict_types=1);

namespace App\Subscribers\Domain;

use App\Subscribers\Domain\Errors\InvalidWebhookAddress;
use Orbel\Domain\ValueObject;

final readonly class WebhookAddress extends ValueObject
{
    public function __construct(public string $value)
    {
        InvalidWebhookAddress::when(!str_starts_with($value, 'https://') || strlen($value) > 2_000);
        InvalidWebhookAddress::when(filter_var($value, FILTER_VALIDATE_URL) === false);
        InvalidWebhookAddress::when(parse_url($value, PHP_URL_USER) !== null);
    }
}
