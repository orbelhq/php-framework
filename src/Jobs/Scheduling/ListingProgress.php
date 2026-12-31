<?php

declare(strict_types=1);

namespace Orbel\Jobs\Scheduling;

use DateTimeImmutable;

/**
 * How far a listing went: the items are in the queue until this one, in the order of their identifiers.
 *
 * @internal
 */
final readonly class ListingProgress
{
    public function __construct(public DateTimeImmutable $scheduledFor, public string $listedUntil = '') {}

    public function until(string $item): self
    {
        return new self($this->scheduledFor, $item);
    }

    /** @return array<string, DateTimeImmutable|string> */
    public function payload(): array
    {
        $start = ['scheduledFor' => $this->scheduledFor];

        return $this->listedUntil === '' ? $start : $start + ['listedUntil' => $this->listedUntil];
    }
}
