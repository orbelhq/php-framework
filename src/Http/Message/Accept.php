<?php

declare(strict_types=1);

namespace Orbel\Http\Message;

/**
 * RFC 9110, section 12.5.1.
 *
 * @internal
 */
final class Accept
{
    // The most precise range decides: "application/json;q=0, */*" refuses JSON.
    private const array RANGES = ['application/json', 'application/*', '*/*'];

    public static function check(string $header): void
    {
        if (trim($header) === '') {
            return;
        }

        $weights = [];

        foreach (explode(',', strtolower($header)) as $range) {
            $parts = array_map(trim(...), explode(';', $range));
            $weights[$parts[0]] = self::weight($parts);
        }

        $range = array_find(self::RANGES, static fn(string $one): bool => isset($weights[$one]));

        if ($range === null || ($weights[$range] ?? 0.0) <= 0.0) {
            throw new Problem(406, 'not_acceptable', 'The API answers in application/json.');
        }
    }

    /** @param list<string> $parts */
    private static function weight(array $parts): float
    {
        $weight = array_find($parts, static fn(string $part): bool => str_starts_with($part, 'q='));

        return $weight === null ? 1.0 : (float) substr($weight, 2);
    }
}
