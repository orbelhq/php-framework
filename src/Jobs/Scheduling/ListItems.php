<?php

declare(strict_types=1);

namespace Orbel\Jobs\Scheduling;

use Closure;
use DateTimeImmutable;
use Orbel\Application\Caller;
use Orbel\Jobs\Queue\JobQueue;
use Orbel\Jobs\Schedule;
use Orbel\Observability\Log;
use Orbel\Persistence\Reads;
use Orbel\Persistence\Transaction\Transaction;

/**
 * The action of the core that adds one job for each item of a schedule (F33).
 *
 * @internal
 */
final readonly class ListItems
{
    private const int ITEMS_AT_ONCE = 1_000;

    /**
     * @param string $field the one of the action that receives an identifier
     * @param Closure(Caller): list<string> $read gives the identifiers
     */
    public function __construct(
        private Schedule $schedule,
        private string $field,
        private Closure $read,
        private WaitingItems $waiting,
        private Transaction $transaction,
    ) {}

    /** @param string $listedUntil the last item that a try before this one put in the queue */
    public function run(Caller $caller, DateTimeImmutable $scheduledFor, string $listedUntil = ''): void
    {
        // An item that ends between the two reads is not listed any more: the other order would do it twice.
        $waiting = $this->waiting->of($this->schedule->name, $this->field);
        $items = ($this->read)($caller);
        $progress = new ListingProgress($scheduledFor, $listedUntil);

        foreach (array_chunk(self::left($items, $waiting, $listedUntil), self::ITEMS_AT_ONCE) as $some) {
            $next = $progress->until(array_last($some));
            $this->transaction->run(fn() => $this->queue($some, $progress, $next));
            $progress = $next;
        }

        if (count($items) > Reads::MOST_IDENTIFIERS) {
            $this->warnTheTeam();
        }
    }

    /**
     * @param list<string> $items
     * @param array<true> $waiting by identifier
     * @return list<string> in their order, so a new try knows which ones are done
     */
    private static function left(array $items, array $waiting, string $listedUntil): array
    {
        $left = array_unique(array_filter(
            array_slice($items, 0, Reads::MOST_IDENTIFIERS),
            static fn(string $item): bool => !isset($waiting[$item]) && strcmp($item, $listedUntil) > 0,
        ));
        sort($left, SORT_STRING);

        return $left;
    }

    /** @param non-empty-list<string> $items */
    private function queue(array $items, ListingProgress $before, ListingProgress $after): void
    {
        new ScheduledJobs($this->transaction)->move($this->schedule, $before, $after);
        new JobQueue($this->transaction)->add($this->schedule, Schedule::ITEM, array_map(
            fn(string $item): array => [$this->field => $item, 'scheduledFor' => $before->scheduledFor],
            $items,
        ));
    }

    private function warnTheTeam(): void
    {
        $most = number_format(Reads::MOST_IDENTIFIERS);
        Log::error(
            'schedule.limit_reached',
            "Only the first {$most} items are done, and the others wait for the next time",
            ['job.action' => $this->schedule->name],
        );
    }
}
