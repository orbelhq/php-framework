<?php

declare(strict_types=1);

namespace Orbel\Persistence\Statement;

use Orbel\Persistence\Mapping\Mapping;

/** @internal */
final class SelectClause
{
    /** @param string $more columns that the core needs too */
    public static function of(Mapping $mapping, string $sql, string ...$more): string
    {
        if (preg_match('/\A\s*FROM\b/i', $sql) !== 1) {
            return $sql;
        }

        return 'SELECT ' . self::columns($mapping, ...$more) . ' ' . ltrim($sql);
    }

    public static function columns(Mapping $mapping, string ...$more): string
    {
        // The lists are found by the identifier, also when a view does not show it.
        $id = $mapping->lists === [] ? [] : ['id'];

        return implode(', ', array_unique([...$id, ...$mapping->columns, ...$more]));
    }
}
