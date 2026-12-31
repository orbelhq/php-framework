<?php

declare(strict_types=1);

namespace Orbel\Jobs;

use DateTimeImmutable;
use Orbel\Persistence\Row;

/**
 * What one action has to do once.
 *
 * @internal
 */
final readonly class Job
{
    /** @param array<int, string> $services the ones that an earlier try called, by the number of the call */
    private function __construct(
        public string $id,
        public string $event,
        public string $payload,
        public string $trace,
        public Attempt $attempt,
        public DateTimeImmutable $occurredAt,
        public array $services,
    ) {}

    /** @param Row $row as it was before this attempt */
    public static function taken(Row $row, DateTimeImmutable $now): self
    {
        return new self(
            $row->text('id'),
            $row->text('event'),
            $row->text('payload'),
            $row->text('trace'),
            Attempt::after($row, $now),
            $row->time('occurred_at'),
            $row->isEmpty('called_services') ? [] : self::services($row->text('called_services')),
        );
    }

    /** @return array<int, string> */
    private static function services(string $json): array
    {
        $services = [];

        foreach ((array) json_decode($json, associative: true, flags: JSON_THROW_ON_ERROR) as $call => $service) {
            $services[(int) $call] = is_string($service) ? $service : '';
        }

        return $services;
    }
}
