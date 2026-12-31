<?php

declare(strict_types=1);

namespace Orbel\Routing;

use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use Uri\WhatWg\Url;

/**
 * The end of an address, that its route announces (H14).
 *
 * @internal
 */
final readonly class Deprecation
{
    /** @param string $guide the page that says what to call instead, as a header can write it */
    private function __construct(
        public DateTimeImmutable $since,
        public DateTimeImmutable $until,
        public string $guide,
    ) {}

    public static function of(string $since, string $until, string $guide): self
    {
        [$first, $last, $url] = [self::startOf($since), self::startOf($until), Url::parse($guide)];

        if ($last < $first) {
            throw new LogicException("->deprecated(): the address would end on {$until}, before {$since} (H14).");
        }

        if ($url === null || !in_array($url->getScheme(), ['http', 'https'], true)) {
            throw new LogicException(
                "->deprecated(guide: '{$guide}'): write a whole address, such as 'https://example.com/guide' (H14).",
            );
        }

        return new self($first, $last, $url->toAsciiString());
    }

    private static function startOf(string $day): DateTimeImmutable
    {
        $start = DateTimeImmutable::createFromFormat('!Y-m-d', $day, new DateTimeZone('UTC'));

        return $start !== false && $start->format('Y-m-d') === $day ? $start : throw new LogicException(
            "->deprecated(): '{$day}' is not a day, such as '2026-06-30' (H14).",
        );
    }
}
