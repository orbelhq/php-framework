<?php

declare(strict_types=1);

namespace Orbel\Persistence\Engine;

use Orbel\Persistence\Statement\Statement;
use UnexpectedValueException;

/** @internal */
final class ScalarQuery
{
    public static function value(OpenConnection $server, string $question): string
    {
        $value = $server->query(Statement::of($question, []))->firstColumn()[0] ?? null;

        if (!is_scalar($value)) {
            throw new UnexpectedValueException("The database did not answer: {$question}");
        }

        return (string) $value;
    }
}
