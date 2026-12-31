<?php

declare(strict_types=1);

namespace Orbel\Jobs\Events;

use DateTimeImmutable;
use LogicException;
use Orbel\Application\Json;
use Orbel\Domain\ShortName;
use Orbel\Domain\Uuid7;
use Orbel\Jobs\Listen;
use Orbel\Observability\Log;
use Orbel\Persistence\Aggregate\Outbox;
use Orbel\Persistence\Aggregate\TableWriter;
use Orbel\Persistence\Statement\ColumnValue;
use Orbel\Persistence\Statement\Statement;
use Orbel\Persistence\Transaction\Transaction;
use Override;

/** @internal */
final readonly class SqlOutbox implements Outbox
{
    private const int MAX_BYTES = 64 << 10;

    public function __construct(
        private Transaction $transaction,
        private Listeners $listeners,
        private EventMetrics $metrics,
    ) {}

    #[Override]
    public function add(string $aggregate, array $events): void
    {
        $now = $this->transaction->currentTime();
        $last = $this->lastPosition($aggregate, $now);
        $jobs = [];

        foreach ($events as $rank => $event) {
            $common = [
                'event_id' => Uuid7::next(),
                'event' => ShortName::of($event::class),
                'payload' => self::payload($event),
                'trace' => Log::traceparent(),
                'position' => $last + $rank + 1,
                'occurred_at' => ColumnValue::plain($now),
            ];

            foreach ($this->listeners->to($event) as $listener) {
                $jobs[] = $common + self::job($listener, $aggregate, $now);
            }
        }

        new TableWriter($this->transaction, 'background_jobs')->insert($jobs);
        $this->metrics->countOnceStored($events, $this->transaction);
    }

    /**
     * Whoever changes this aggregate holds its line, so nobody else adds an event of it at the same time. The time
     * makes sure that a position never comes back once its job is done.
     */
    private function lastPosition(string $aggregate, DateTimeImmutable $now): int
    {
        $sql = 'SELECT COALESCE(MAX(position), 0) AS position FROM background_jobs WHERE aggregate = ?';

        $last = array_first($this->transaction->rows(Statement::of($sql, [$aggregate])))?->integer('position') ?? 0;

        return max($last, (int) $now->format('Uu'));
    }

    /** @return array<string, bool|int|string|null> what is different for each listener of one event */
    private static function job(Listen $listener, string $aggregate, DateTimeImmutable $now): array
    {
        return [
            'id' => Uuid7::next(),
            'action' => $listener->name,
            'domain' => $listener->domain,
            'aggregate' => $listener->keepsOrder ? $aggregate : null,
            'available_at' => ColumnValue::plain($now->modify("+{$listener->delaySeconds} seconds")),
        ];
    }

    private static function payload(object $event): string
    {
        $payload = Json::write((object) get_object_vars($event));

        return strlen($payload) <= self::MAX_BYTES ? $payload : throw new LogicException(
            $event::class . ' holds more than 64 KB. Give it identifiers, and let its listeners read the rest (V5).',
        );
    }
}
