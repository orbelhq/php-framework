<?php

declare(strict_types=1);

namespace Energy\Meters\Application;

use DateTimeImmutable;
use Energy\Meters\Domain\ReadingId;
use Orbel\Application\View;

final readonly class ReadingView extends View
{
    public function __construct(
        public ReadingId $id,
        public string $meter,
        public DateTimeImmutable $scheduledFor,
        public string $callerId,
    ) {}
}
