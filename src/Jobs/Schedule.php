<?php

declare(strict_types=1);

namespace Orbel\Jobs;

use Closure;
use DateTimeZone;
use LogicException;
use Orbel\Jobs\Scheduling\CronRecurrence;
use Orbel\Jobs\Scheduling\IntervalRecurrence;
use Orbel\Jobs\Scheduling\ItemQuery;
use Orbel\Jobs\Scheduling\ListingJob;
use Orbel\Jobs\Scheduling\Recurrence;
use Override;

final class Schedule extends DeclaredJob
{
    /** @internal what asks for an action when its time comes, where a listener has the name of its event */
    public const string TIME = 'schedule';

    /** @internal what asks for it once more for each item */
    public const string ITEM = 'schedule.each';

    /** @internal */
    public private(set) ?ItemQuery $items = null;

    /** Null for `every()`, that follows no clock. */
    private ?CronRecurrence $hours = null;

    /** @param class-string $action */
    private function __construct(
        /** @internal */
        public private(set) Recurrence $recurrence,
        string $action,
        string $domain,
    ) {
        parent::__construct(self::TIME, $action, $domain);
        $this->mostAtOnce = 1;
    }

    /**
     * `Schedule::every('10 minutes', CloseUnpaidOrder::class)`: one minute at least.
     *
     * @param class-string $action
     */
    public static function every(string $duration, string $action): self
    {
        return self::when(self::read($action, static fn(): Recurrence => new IntervalRecurrence($duration)), $action);
    }

    /**
     * `Schedule::daily('03:00', ArchiveReceipt::class)`, in UTC.
     *
     * @param class-string $action
     */
    public static function daily(string $hour, string $action): self
    {
        if (preg_match('/\A([01]\d|2[0-3]):([0-5]\d)\z/', $hour, $part) !== 1) {
            throw new LogicException("{$action}: \"{$hour}\" is not an hour. Write it as '03:00' (F3).");
        }

        return self::cron((int) $part[2] . ' ' . (int) $part[1] . ' * * *', $action);
    }

    /**
     * `Schedule::cron('0 8 * * 1', SendWeeklyReport::class)`: each Monday at 8, in UTC.
     *
     * @param string $fields the minute, the hour, the day, the month and the day of the week
     * @param class-string $action
     */
    public static function cron(string $fields, string $action): self
    {
        $utc = new DateTimeZone('UTC');
        $hours = self::read($action, static fn(): CronRecurrence => new CronRecurrence($fields, $utc));
        $schedule = self::when($hours, $action);
        $schedule->hours = $hours;

        return $schedule;
    }

    /**
     * @template T of Recurrence
     * @param Closure(): T $recurrence
     * @return T
     */
    private static function read(string $action, Closure $recurrence): Recurrence
    {
        try {
            return $recurrence();
        } catch (LogicException $mistake) {
            throw new LogicException("{$action}: {$mistake->getMessage()}", previous: $mistake);
        }
    }

    /** @param class-string $action */
    private static function when(Recurrence $recurrence, string $action): self
    {
        $file = JobCollector::opened($action);
        $schedule = new self($recurrence, $action, $file->domain);
        $file->add($schedule);

        return $schedule;
    }

    /** `->timeZone('Europe/Paris')`: the hour is the one of this place. */
    public function timeZone(string $name): self
    {
        if ($this->hours === null) {
            throw new LogicException(
                "{$this->action}: every() follows the time that passes, the same everywhere. "
                . 'For the hour of one place, write daily() or cron() (F16).',
            );
        }

        if (!in_array($name, DateTimeZone::listIdentifiers(), true)) {
            throw new LogicException(
                "{$this->action}: \"{$name}\" is not a time zone. Write it as 'Europe/Paris' (F3).",
            );
        }

        $this->recurrence = $this->hours->in(new DateTimeZone($name));

        return $this;
    }

    /**
     * `->each(ReceiptQueries::class, 'listOldReceipts')`: the action runs once for each identifier that this method
     * lists, 100,000 at most.
     *
     * @param class-string $queries
     */
    public function each(string $queries, string $method): self
    {
        $this->items = ItemQuery::of($queries, $method, $this->action);
        $this->event = self::ITEM;
        $this->mostAtOnce = null;

        return $this;
    }

    /** `->each(…)->concurrency(5)`: five items at the same time at most, on all the servers together. */
    #[Override]
    public function concurrency(int $jobs): static
    {
        if ($this->items === null) {
            throw new LogicException(
                "{$this->action}: a task never runs twice at the same time (F14). "
                . 'Write ->each(…) before ->concurrency(…): it counts the items.',
            );
        }

        return parent::concurrency($jobs);
    }

    /** @internal */
    public function listing(): ListingJob
    {
        $listing = new ListingJob($this->name, $this->domain);

        return $this->timeoutSeconds > $listing->timeoutSeconds
            ? $listing->timeout("{$this->timeoutSeconds} seconds")
            : $listing;
    }
}
