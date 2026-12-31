<?php

declare(strict_types=1);

namespace Orbel\Persistence\Statement;

use Orbel\Observability\Log;

/** @internal */
final class SlowStatement
{
    private const float MILLISECONDS = 500;

    /** @param float $duration in milliseconds */
    public static function notice(string $sql, float $duration): void
    {
        if ($duration < self::MILLISECONDS) {
            return;
        }

        $text = trim((string) preg_replace('/\s+/', ' ', $sql));
        $fields = ['db.query.text' => $text, 'duration_ms' => round($duration, 1)];
        Log::warn('database.slow', 'A statement was slow', $fields);
    }
}
