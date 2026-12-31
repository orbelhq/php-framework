<?php

declare(strict_types=1);

namespace Orbel\Jobs\Scheduling;

use Cron\CronExpression;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use LogicException;
use Override;
use RuntimeException;

/**
 * Follows the hours that a clock shows in one place.
 *
 * @internal
 */
final readonly class CronRecurrence implements Recurrence
{
    #[Override]
    public string $text;

    /** @var array<string, string> */
    #[Override]
    public array $written;

    private CronExpression $hours;

    private WallClock $clock;

    public function __construct(private string $fields, DateTimeZone $zone)
    {
        $this->text = "{$fields} {$zone->getName()}";
        $this->written = ['cron' => $fields, 'timeZone' => $zone->getName()];
        $this->clock = new WallClock($zone);

        try {
            $this->hours = CronFields::areValid($fields)
                ? new CronExpression($fields)
                : throw new InvalidArgumentException('The fields have a mistake.');
            $this->nextAfter(new DateTimeImmutable('@0'));
        } catch (InvalidArgumentException|RuntimeException $error) {
            throw new LogicException(
                "\"{$fields}\" never comes, or has a mistake. "
                . 'Write the minute, the hour, the day, the month and the day of the week: '
                . "each Monday at 8 is '0 8 * * 1' (F3).",
                previous: $error,
            );
        }
    }

    public function in(DateTimeZone $zone): self
    {
        return new self($this->fields, $zone);
    }

    #[Override]
    public function lastUntil(DateTimeImmutable $now): DateTimeImmutable
    {
        $last = $this->hours->getPreviousRunDate($this->clock->latest($now), allowCurrentDate: true, timeZone: 'UTC');

        return $this->clock->instantOf($last);
    }

    #[Override]
    public function nextAfter(DateTimeImmutable $now): DateTimeImmutable
    {
        return $this->clock->instantOf($this->hours->getNextRunDate($this->clock->latest($now), timeZone: 'UTC'));
    }
}
