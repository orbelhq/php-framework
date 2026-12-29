<?php

declare(strict_types=1);

namespace Orbel\Observability;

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
    private const string BETWEEN_MESSAGES = ' < ';

    /** The texts of PHP, such as `Unhandled match case 'a'` or `7 is not a valid backing value for enum A`. */
    private const string RECEIVED_VALUE = '/(["\']).*\1|\A-?\d+(?= is not a valid)|(?<=match case )-?\d.*/s';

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
        $chain = self::chain($error);
        $messages = self::messages($chain);
        $shortened = self::shortened($messages);

        return [
            'exception.type' => $error::class,
            'exception.message' => implode(self::BETWEEN_MESSAGES, $shortened),
            'exception.stacktrace' => implode("\n", [...self::places($chain), ...self::calls($error)]),
            JsonLine::TRUNCATED => $shortened !== $messages,
        ];
    }

    /** @return non-empty-list<Throwable> */
    private static function chain(Throwable $error): array
    {
        $chain = [$error];

        for ($cause = $error->getPrevious(); $cause !== null; $cause = $cause->getPrevious()) {
            $chain[] = $cause;
        }

        return $chain;
    }

    /**
     * @param non-empty-list<Throwable> $chain
     * @return non-empty-list<string>
     */
    private static function messages(array $chain): array
    {
        $safeTexts = self::safeTexts($chain);
        $messages = [];

        foreach ($chain as $position => $error) {
            $type = $position === 0 ? '' : $error::class . ': ';
            $messages[] = $type . strtr($error->getMessage(), $safeTexts);
        }

        return $messages;
    }

    /**
     * An exception often repeats the text of its cause, so each text is replaced in the whole chain.
     *
     * @param non-empty-list<Throwable> $chain
     * @return array<string, string>
     */
    private static function safeTexts(array $chain): array
    {
        $texts = [];

        foreach ($chain as $error) {
            $text = $error->getMessage();

            if ($error instanceof PDOException) {
                $texts[$text] = 'SQL error ' . $error->getCode();
            } elseif ($error instanceof ValueError || $error instanceof UnhandledMatchError) {
                $texts[$text] = (string) preg_replace(self::RECEIVED_VALUE, JsonLine::HIDDEN, $text);
            }
        }

        return $texts;
    }

    /**
     * Each message has the same share of the field, so that the first cause is never cut off.
     *
     * @param non-empty-list<string> $messages
     * @return non-empty-list<string>
     */
    private static function shortened(array $messages): array
    {
        $share = intdiv(JsonLine::LONGEST_VALUE, count($messages)) - strlen(self::BETWEEN_MESSAGES);

        $cut = static fn(string $message): string => mb_strcut($message, 0, max(0, $share), 'UTF-8');

        return array_map($cut, $messages);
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
