<?php

declare(strict_types=1);

namespace Orbel\Jobs\Queue;

use Orbel\Persistence\Row;

/**
 * A job as the table holds it, for who looks at the queue.
 *
 * @internal
 */
final readonly class StoredJob
{
    /** @param string $aggregate the thing whose other jobs wait behind this one, empty when there is none (F24) */
    private function __construct(
        public string $id,
        public string $action,
        public string $event,
        public string $payload,
        public string $aggregate,
        public string $state,
    ) {}

    public static function of(Row $row): self
    {
        return new self(
            $row->text('id'),
            $row->text('action'),
            $row->text('event'),
            $row->text('payload'),
            $row->isEmpty('aggregate') ? '' : $row->text('aggregate'),
            self::stateOf($row),
        );
    }

    private static function stateOf(Row $row): string
    {
        if ($row->isEmpty('available_at')) {
            return 'set aside';
        }

        $next = match (true) {
            $row->integer('failures') > 0 => 'failed, tried again',
            $row->integer('attempts') > 0 => 'tried again',
            default => 'due',
        };

        return "{$next} at {$row->time('available_at')->format('Y-m-d H:i:s')} UTC";
    }
}
