<?php

declare(strict_types=1);

namespace Orbel\Persistence\Backup;

use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;

/**
 * How old the copies of this server are, by their names (G11).
 *
 * @internal
 */
final readonly class BackupAges
{
    /** What a program that was killed leaves has the same name, with an end of its own. */
    private const string NAME = '/^app-(\d{8}-\d{6})\.%s(?:\.[0-9a-f]+\.part)?$/D';

    public function __construct(
        private BackupFolder $folder,
        private Backup $backup,
        private ClockInterface $clock,
    ) {}

    /** The last copy is more than 24 hours old, or there is none. */
    public function isBackupDue(): bool
    {
        $last = $this->lastCopy();

        return $last === '' || $this->isOlderThan($last, '24 hours');
    }

    /** Never the last copy, whatever its age. A copy that was not finished in a day never will be. */
    public function eraseOlderThan(int $days): void
    {
        $last = $this->lastCopy();

        foreach ($this->folder->names() as $name) {
            $limit = self::isUnfinished($name) ? '24 hours' : "{$days} days";

            if ($name !== $last && $this->isOlderThan($name, $limit)) {
                $this->folder->remove($name);
            }
        }
    }

    /** @return string its name, empty when there is none. A copy of tomorrow, left by a wrong clock, does not count. */
    public function lastCopy(): string
    {
        $isCopyOfThePast = fn(string $name): bool
            => !self::isUnfinished($name) && $this->isOlderThan($name, '0 seconds');
        $copies = array_filter($this->folder->names(), $isCopyOfThePast);

        return $copies === [] ? '' : max($copies);
    }

    private static function isUnfinished(string $name): bool
    {
        return str_ends_with($name, '.part');
    }

    /** @return bool false for a file that is not a copy of this kind of database */
    private function isOlderThan(string $name, string $duration): bool
    {
        preg_match(sprintf(self::NAME, $this->backup->extension()), $name, $found);
        $time = DateTimeImmutable::createFromFormat('Ymd-His', $found[1] ?? '', new DateTimeZone('UTC'));

        return $time !== false && $time <= $this->clock->now()->modify("-{$duration}");
    }
}
