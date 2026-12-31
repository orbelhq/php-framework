<?php

declare(strict_types=1);

namespace Orbel\Jobs\Scheduling;

use DateTimeImmutable;
use LogicException;
use Orbel\Clock\Duration;
use Override;

/**
 * Follows the time that passes, whatever the hour is anywhere (F16).
 *
 * @internal
 */
final readonly class IntervalRecurrence implements Recurrence
{
    private const int SHORTEST = 60;

    #[Override]
    public string $text;

    /** @var array<string, string> */
    #[Override]
    public array $written;

    private int $seconds;

    public function __construct(string $text)
    {
        $this->text = $text;
        $this->written = ['every' => $text];
        $seconds = Duration::inSeconds($text) ?? 0;
        $this->seconds = $seconds >= self::SHORTEST ? $seconds : throw new LogicException(
            "\"{$text}\" is not an interval. Write it as '10 minutes' or '2 hours', one minute at least (F17).",
        );
    }

    #[Override]
    public function lastUntil(DateTimeImmutable $now): DateTimeImmutable
    {
        return new DateTimeImmutable('@' . intdiv($now->getTimestamp(), $this->seconds) * $this->seconds);
    }

    #[Override]
    public function nextAfter(DateTimeImmutable $now): DateTimeImmutable
    {
        return $this->lastUntil($now)->modify("+{$this->seconds} seconds");
    }
}
