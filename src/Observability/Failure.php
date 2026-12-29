<?php

declare(strict_types=1);

namespace Orbel\Observability;

use PDOException;
use Throwable;

/**
 * Never the arguments of a call: they can hold a secret.
 *
 * @internal
 */
final class Failure
{
    /** @return array<string, string> */
    public static function fields(Throwable $error): array
    {
        return [
            'exception.type' => $error::class,
            'exception.message' => implode(' < ', self::messages($error)),
            'exception.stacktrace' => implode("\n", self::calls($error)),
        ];
    }

    /** @return list<string> */
    private static function messages(Throwable $error): array
    {
        $messages = [self::message($error)];

        for ($cause = $error->getPrevious(); $cause !== null; $cause = $cause->getPrevious()) {
            $messages[] = $cause::class . ': ' . self::message($cause);
        }

        return $messages;
    }

    /** The text of a database error can quote a row. */
    private static function message(Throwable $error): string
    {
        return $error instanceof PDOException ? 'SQL error ' . $error->getCode() : $error->getMessage();
    }

    /** @return list<string> */
    private static function calls(Throwable $error): array
    {
        $calls = [$error->getFile() . ':' . $error->getLine()];

        foreach ($error->getTrace() as $call) {
            $place = ($call['file'] ?? 'php') . ':' . ($call['line'] ?? 0);
            $method = ($call['class'] ?? '') . ($call['type'] ?? '') . $call['function'];
            $calls[] = "{$place} {$method}";
        }

        return $calls;
    }
}
