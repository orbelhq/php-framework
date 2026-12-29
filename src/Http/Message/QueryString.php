<?php

declare(strict_types=1);

namespace Orbel\Http\Message;

use stdClass;

/** @internal */
final class QueryString
{
    /** A name that is there twice becomes a list, which every field of an address refuses. */
    public static function read(string $text): stdClass
    {
        $values = [];

        foreach (array_filter(explode('&', $text), static fn(string $pair): bool => $pair !== '') as $pair) {
            $parts = explode('=', $pair, 2);
            $values[urldecode($parts[0])][] = urldecode($parts[1] ?? '');
        }

        return (object) array_map(static fn(array $all): array|string => count($all) === 1 ? $all[0] : $all, $values);
    }
}
