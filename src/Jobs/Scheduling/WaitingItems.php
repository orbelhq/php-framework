<?php

declare(strict_types=1);

namespace Orbel\Jobs\Scheduling;

use Orbel\Jobs\Schedule;
use Orbel\Persistence\Row;
use Orbel\Persistence\Source;
use Orbel\Persistence\Statement\Statement;

/**
 * The items of a schedule that are still in the queue: they wait, run, or are set aside.
 *
 * @internal
 */
final readonly class WaitingItems
{
    private const int LINES_AT_ONCE = 10_000;

    private const string LINES = 'SELECT id, payload FROM background_jobs '
        . 'WHERE id > ? AND action = ? AND event = ? ORDER BY id LIMIT ' . self::LINES_AT_ONCE;

    public function __construct(private Source $database) {}

    /**
     * @param string $field the one that holds the identifier
     * @return array<true> by identifier
     */
    public function of(string $action, string $field): array
    {
        $found = [];
        $id = '';

        do {
            $lines = $this->database->rows(Statement::of(self::LINES, [$id, $action, Schedule::ITEM]));

            foreach ($lines as $line) {
                $id = $line->text('id');
                $found += self::itemIn($line, $field);
            }
        } while (count($lines) === self::LINES_AT_ONCE);

        return $found;
    }

    /** @return array<true> */
    private static function itemIn(Row $line, string $field): array
    {
        $payload = json_decode($line->text('payload'), associative: true, flags: JSON_THROW_ON_ERROR);
        $item = is_array($payload) ? $payload[$field] ?? null : null;

        return is_string($item) ? [$item => true] : [];
    }
}
