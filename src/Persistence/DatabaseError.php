<?php

declare(strict_types=1);

namespace Orbel\Persistence;

use PDOException;
use RuntimeException;

/**
 * The sentence of the database can quote what a person sent, so this one does not repeat it.
 *
 * @internal
 */
final class DatabaseError extends RuntimeException
{
    /** @param string $key the unique key that refused, when one did */
    public function __construct(
        public readonly Failure $failure,
        PDOException $cause,
        string $sql,
        public readonly string $key = '',
    ) {
        $text = trim((string) preg_replace('/\s+/', ' ', $sql));

        parent::__construct("The database refused ({$cause->getCode()}, {$failure->name}): {$text}", previous: $cause);
    }
}
