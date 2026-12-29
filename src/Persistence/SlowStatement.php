<?php

declare(strict_types=1);

namespace Orbel\Persistence;

use Orbel\Observability\Log;

/** @internal */
final class SlowStatement
{
    private const float MILLISECONDS = 500;

    /** @param int $start what `hrtime(true)` said before the statement */
    public static function notice(string $sql, int $start): void
    {
        $duration = (hrtime(true) - $start) / 1e6;

        if ($duration < self::MILLISECONDS) {
            return;
        }

        $text = trim((string) preg_replace('/\s+/', ' ', $sql));
        $fields = ['db.query.text' => $text, 'duration_ms' => round($duration, 1)];
        Log::warn('database.slow', 'A statement was slow', $fields);
    }
}
