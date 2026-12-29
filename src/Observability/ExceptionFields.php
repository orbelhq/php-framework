<?php

declare(strict_types=1);

namespace Orbel\Observability;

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
        . '|(?<=\AUnhandled match case )(?!of type ).*/s';

    private const string REFUSED_DATE = '/(?<= )\(.*\)/s';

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
        $messages = self::messages($chain);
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
     * @return non-empty-list<string>
     */
    private static function messages(array $chain): array
    {
        $safeTexts = array_replace(...array_map(self::safeTexts(...), $chain));
        unset($safeTexts['']);
        $messages = [];

        foreach ($chain as $position => $error) {
            $type = $position === 0 ? '' : $error::class . ': ';
            $text = $error instanceof PDOException ? self::sqlError($error) : $error->getMessage();
            $messages[] = $type . strtr($text, $safeTexts);
        }

        return $messages;
    }

    /**
     * An exception often repeats the text of its cause, so each text is replaced in the whole chain.
     *
     * @return array<string, string>
     */
    private static function safeTexts(Throwable $error): array
    {
        $text = $error->getMessage();

        return match (true) {
            $error instanceof PDOException => [
                $text => self::sqlError($error),
                self::driverText($error) => self::sqlError($error),
            ],
            $error instanceof DateException => [$text => self::withoutValue(self::REFUSED_DATE, $text)],
            $error instanceof ValueError, $error instanceof UnhandledMatchError => [
                $text => self::withoutValue(self::REFUSED_VALUE, $text),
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

    private static function withoutValue(string $pattern, string $text): string
    {
        return (string) preg_replace($pattern, JsonLine::HIDDEN, $text);
    }

    /**
     * When all does not fit, each message has the same share, so that the first cause is never cut off.
     *
     * @param non-empty-list<string> $messages
     */
    private static function joined(array $messages): string
    {
        $message = implode(self::BETWEEN_MESSAGES, $messages);

        if (JsonLine::cut($message, JsonLine::LONGEST_VALUE) === $message) {
            return $message;
        }

        $share = intdiv(JsonLine::LONGEST_VALUE, count($messages)) - strlen(self::BETWEEN_MESSAGES);
        $cut = static fn(string $message): string => JsonLine::cut($message, $share);

        return implode(self::BETWEEN_MESSAGES, array_map($cut, $messages));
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
            $place = ($call['file'] ?? 'php') . ':' . ($call['line'] ?? 0);
            $method = ($call['class'] ?? '') . ($call['type'] ?? '') . $call['function'];
            $calls[] = "{$place} {$method}";
        }

        return $calls;
    }
}
