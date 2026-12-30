<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client\Parcels;

use Orbel\Tests\Validation\Visits\EmailAddress;

final readonly class Stop
{
    public function __construct(public string $cityName, public ?EmailAddress $contact = null) {}
}
