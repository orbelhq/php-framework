<?php

declare(strict_types=1);

namespace Orbel\Persistence\Engine;

use PDO;
use UnexpectedValueException;

/** @internal */
final class ScalarQuery
{
    public static function value(PDO $server, string $question): string
    {
        $answer = $server->query($question);
        $value = $answer === false ? null : $answer->fetchColumn();

        if (!is_scalar($value)) {
            throw new UnexpectedValueException("The database did not answer: {$question}");
        }

        return (string) $value;
    }
}
