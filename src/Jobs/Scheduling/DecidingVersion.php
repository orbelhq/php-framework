<?php

declare(strict_types=1);

namespace Orbel\Jobs\Scheduling;

use DateTimeImmutable;

/**
 * Says whether this version decides the times of a schedule when the table has the ones of another version.
 * The last one that starts decides. The other leaves its times for five minutes, then takes the schedule back.
 *
 * @internal
 */
final class DecidingVersion
{
    /** Longer than most updates: after this, the other version is probably gone. */
    private const int SECONDS_LEFT_TO_ANOTHER = 300;

    /** @var array<string, ?DateTimeImmutable> by schedule: null while the table has the times of this version */
    private array $anotherSince = [];

    public function seesItsTimes(string $schedule): void
    {
        $this->anotherSince[$schedule] = null;
    }

    public function seesOtherTimes(string $schedule, DateTimeImmutable $now): void
    {
        if ($this->decides($schedule)) {
            return;
        }

        $since = $this->anotherSince[$schedule] ??= $now;

        if ($since <= $now->modify('-' . self::SECONDS_LEFT_TO_ANOTHER . ' seconds')) {
            unset($this->anotherSince[$schedule]);
        }
    }

    public function decides(string $schedule): bool
    {
        return !array_key_exists($schedule, $this->anotherSince);
    }
}
