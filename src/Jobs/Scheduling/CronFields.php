<?php

declare(strict_types=1);

namespace Orbel\Jobs\Scheduling;

/**
 * The five fields of `cron()`. Each one has numbers, a star, lists such as `1,15`, ranges such as `1-5`, or a star or a
 * range with a step, such as `1-23/2`.
 *
 * @internal
 */
final readonly class CronFields
{
    /** The smallest and the greatest value of the minute, the hour, the day, the month and the day of the week. */
    private const array LIMITS = [[0, 59], [0, 23], [1, 31], [1, 12], [0, 7]];

    /** The table of the schedules has 255 characters, and the time zone follows the fields. */
    private const int LONGEST = 200;

    private const string PART = '~\A(?:\*|(?<first>\d{1,2})(?:-(?<last>\d{1,2}))?)(?:/(?<step>\d{1,2}))?\z~';

    public static function areValid(string $text): bool
    {
        $fields = explode(' ', $text);

        return strlen($text) <= self::LONGEST && count($fields) === count(self::LIMITS) && array_all(
            $fields,
            static fn(string $field, int $rank): bool => array_all(
                explode(',', $field),
                static fn(string $part): bool => self::isPart($part, ...self::LIMITS[$rank]),
            ),
        );
    }

    private static function isPart(string $part, int $smallest, int $greatest): bool
    {
        if (preg_match(self::PART, $part, $found, PREG_UNMATCHED_AS_NULL) !== 1) {
            return false;
        }

        $first = (int) ($found['first'] ?? $smallest);
        $last = (int) ($found['last'] ?? $found['first'] ?? $greatest);
        $step = (int) ($found['step'] ?? 1);

        return $smallest <= $first && $first <= $last && $last <= $greatest && $step >= 1 && $step <= $greatest;
    }
}
