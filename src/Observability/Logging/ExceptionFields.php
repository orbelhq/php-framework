<?php

declare(strict_types=1);

namespace Orbel\Observability\Logging;

use DateException;
use PDOException;
use Throwable;
use UnhandledMatchError;
use ValueError;

/**
 * Never the arguments of a call: they can hold a secret.
 *
 * @internal
 */
final class ExceptionFields
{
    private const int MOST_CAUSES = 7;

    private const string BETWEEN_MESSAGES = ' < ';

    /** What PHP writes in the texts of its own exceptions around the value that it refuses. */
    private const string REFUSED_VALUE = '/\A.*(?= is not a valid backing value for enum )'
        . '|(?<=\AUnhandled match case )(?!of type ).*'
        . '|(?<=time string |bad format |bad timezone )\(.*\)/s';

    /**
     * @return array{
     *     'exception.type': string,
     *     'exception.message': string,
     *     'exception.stacktrace': string,
     *     truncated: bool,
     * }
     */
    public static function of(Throwable $error): array
    {
        $causes = self::causes($error);
        $chain = [$error, ...array_slice($causes, -self::MOST_CAUSES)];
        $messages = self::messages($chain, self::safeTexts([$error, ...$causes]));
        $message = self::joined($messages);

        return [
            'exception.type' => $error::class,
            'exception.message' => $message,
            'exception.stacktrace' => implode("\n", [...self::places($chain), ...self::calls($error)]),
            JsonLine::TRUNCATED => count($causes) > self::MOST_CAUSES
                || $message !== implode(self::BETWEEN_MESSAGES, $messages),
        ];
    }

    /** @return list<Throwable> */
    private static function causes(Throwable $error): array
    {
        $causes = [];

        for ($cause = $error->getPrevious(); $cause !== null; $cause = $cause->getPrevious()) {
            $causes[] = $cause;
        }

        return $causes;
    }

    /**
     * @param non-empty-list<Throwable> $chain
     * @param array<string, string> $safeTexts
     * @return non-empty-list<string>
     */
    private static function messages(array $chain, array $safeTexts): array
    {
        $messages = [];

        foreach ($chain as $position => $error) {
            $type = $position === 0 ? '' : $error::class . ': ';
            $text = $error instanceof PDOException ? self::sqlError($error) : $error->getMessage();
            $messages[] = $type . str_replace(array_keys($safeTexts), array_values($safeTexts), $text);
        }

        return $messages;
    }

    /**
     * An exception often repeats the text of its cause, so each text is replaced in the whole chain, the longest first.
     *
     * @param non-empty-list<Throwable> $errors
     * @return array<string, string>
     */
    private static function safeTexts(array $errors): array
    {
        $safeTexts = array_replace(...array_map(self::safeTextsOf(...), $errors));
        unset($safeTexts['']);
        uksort($safeTexts, static fn(int|string $a, int|string $b): int => strlen((string) $b) <=> strlen((string) $a));

        return $safeTexts;
    }

    /** @return array<string, string> */
    private static function safeTextsOf(Throwable $error): array
    {
        $text = $error->getMessage();

        return match (true) {
            $error instanceof PDOException => [
                $text => self::sqlError($error),
                self::driverText($error) => self::sqlError($error),
            ],
            $error instanceof DateException, $error instanceof ValueError, $error instanceof UnhandledMatchError => [
                $text => (string) preg_replace(self::REFUSED_VALUE, JsonLine::HIDDEN, $text),
            ],
            default => [],
        };
    }

    private static function sqlError(PDOException $error): string
    {
        return 'SQL error ' . $error->getCode();
    }

    /** The same text, without the code that PDO writes before it. */
    private static function driverText(PDOException $error): string
    {
        $text = $error->errorInfo[2] ?? null;

        return is_string($text) ? $text : '';
    }

    /**
     * The shortest message first: what it does not use goes to the others, and the first cause always keeps a part.
     *
     * @param non-empty-list<string> $messages
     */
    private static function joined(array $messages): string
    {
        $left = count($messages);
        $room = JsonLine::MAX_VALUE - strlen(self::BETWEEN_MESSAGES) * ($left - 1);
        uasort($messages, static fn(string $a, string $b): int => JsonLine::size($a) <=> JsonLine::size($b));

        foreach ($messages as $position => $message) {
            $messages[$position] = JsonLine::cut($message, intdiv($room, $left--));
            $room -= JsonLine::size($messages[$position]);
        }

        ksort($messages);

        return implode(self::BETWEEN_MESSAGES, $messages);
    }

    /**
     * @param non-empty-list<Throwable> $chain
     * @return list<string>
     */
    private static function places(array $chain): array
    {
        $places = [];

        foreach ($chain as $position => $error) {
            $type = $position === 0 ? '' : $error::class . ' ';
            $places[] = "{$type}{$error->getFile()}:{$error->getLine()}";
        }

        return $places;
    }

    /** @return list<string> */
    private static function calls(Throwable $error): array
    {
        $calls = [];

        foreach ($error->getTrace() as $call) {
            $location = ($call['file'] ?? 'php') . ':' . ($call['line'] ?? 0);
            $method = ($call['class'] ?? '') . ($call['type'] ?? '') . $call['function'];
            $calls[] = "{$location} {$method}";
        }

        return $calls;
    }
}
