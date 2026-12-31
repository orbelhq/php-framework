<?php

declare(strict_types=1);

namespace Witness\Visits\Application;

use DateTimeImmutable;
use Orbel\Domain\ListOf;
use Orbel\Validation\Between;
use Orbel\Validation\Example;
use Orbel\Validation\Length;
use Witness\Visits\Domain\EmailAddress;
use Witness\Visits\Domain\PhoneNumber;
use Witness\Visits\Domain\ReminderDay;

final class PlanVisitInput
{
    public DateTimeImmutable $startsAt;

    /** @var list<PhoneNumber> */
    #[ListOf(PhoneNumber::class)]
    public array $phones;

    public ?EmailAddress $email = null;

    public ?ReminderDay $reminderOn = null;

    #[Length(1, 20)]
    #[Example('Near the window')]
    public ?string $note = null;

    #[Between(1, 50)]
    public int $guests = 1;
}
