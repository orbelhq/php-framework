<?php

declare(strict_types=1);

namespace Energy\Meters\Application;

use DateTimeImmutable;
use Energy\Meters\Domain\Reading;
use Energy\Meters\Domain\ReadingId;
use Energy\Meters\Domain\ReadingRepository;
use Orbel\Application\Caller;

final readonly class RecordEvenHour
{
    public function __construct(private ReadingRepository $readings) {}

    public function run(Caller $caller, DateTimeImmutable $scheduledFor): void
    {
        $this->readings->save(Reading::take(ReadingId::new(), 'even-hours', $scheduledFor, $caller->id));
    }
}
