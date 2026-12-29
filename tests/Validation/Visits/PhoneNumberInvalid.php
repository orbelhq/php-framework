<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

use Orbel\Domain\Error\Invalid;
use Override;

final class PhoneNumberInvalid extends Invalid
{
    #[Override]
    protected $message = 'A phone number starts with + and the country code.';
}
