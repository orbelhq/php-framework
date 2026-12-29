<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

use DateTimeImmutable;
use Orbel\Domain\ListOf;
use Orbel\Validation\Between;
use Orbel\Validation\Length;
use Orbel\Validation\OneOf;

final class PlanVisitInput
{
    public DateTimeImmutable $startsAt;

    /** @var list<PhoneNumber> */
    #[ListOf(PhoneNumber::class)]
    #[Length(1, 3)]
    public array $phones;

    public ?EmailAddress $email = null;

    #[Length(1, 20)]
    public ?string $note = null;

    #[Between(1, 50)]
    public int $guests = 1;

    public bool $isUrgent = false;

    public VisitKind $kind = VisitKind::Rent;

    #[OneOf('fr', 'en')]
    public string $language = 'fr';

    public ?Period $period = null;

    public ?Seats $seats = null;

    public ?Weight $luggage = null;

    public ?Discount $discount = null;
}
