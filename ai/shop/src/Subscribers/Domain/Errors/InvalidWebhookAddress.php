<?php

declare(strict_types=1);

namespace App\Subscribers\Domain\Errors;

use Orbel\Domain\Error\Invalid;
use Override;

final class InvalidWebhookAddress extends Invalid
{
    #[Override]
    protected $message = 'An address begins with https://, without a user, and has 2,000 characters at most.';
}
