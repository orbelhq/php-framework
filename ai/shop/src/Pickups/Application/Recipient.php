<?php

declare(strict_types=1);

namespace App\Pickups\Application;

use App\Pickups\Domain\PhoneNumber;
use DateTimeImmutable;
use Orbel\Application\View;

final readonly class Recipient extends View
{
    public function __construct(
        public ?string $email,
        public PhoneNumber $phone,
        public string $locker,
        public ?DateTimeImmutable $collectedAt,
    ) {}
}
