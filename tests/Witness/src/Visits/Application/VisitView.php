<?php

declare(strict_types=1);

namespace Witness\Visits\Application;

use DateTimeImmutable;
use Orbel\Application\View;
use Orbel\Domain\ListOf;
use Witness\Visits\Domain\EmailAddress;
use Witness\Visits\Domain\PhoneNumber;
use Witness\Visits\Domain\ReminderDay;
use Witness\Visits\Domain\VisitId;

final readonly class VisitView extends View
{
    /** @param list<PhoneNumber> $phones */
    public function __construct(
        public VisitId $id,
        public DateTimeImmutable $startsAt,
        #[ListOf(PhoneNumber::class)]
        public array $phones,
        public ?EmailAddress $email,
        public ?ReminderDay $reminderOn,
        public ?string $note,
        public int $guests,
    ) {}
}
