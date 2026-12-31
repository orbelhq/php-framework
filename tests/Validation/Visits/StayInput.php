<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

use DateTimeImmutable;

final readonly class StayInput
{
    public function __construct(
        public Rooms $needed,
        public ?Rooms $spare = null,
        public Stay $stay = new Stay(new DateTimeImmutable()),
        public DoorCode $code = new DoorCode('1234'),
        public GuestEmail $email = new GuestEmail('Ada@example.com'),
    ) {}
}
