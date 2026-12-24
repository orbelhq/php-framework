<?php

declare(strict_types=1);

namespace Orbel\Log;

use Throwable;

/**
 * What a log line and a debug response tell about an error: its class and message, where it was thrown, the errors
 * that caused it and its calls. The arguments of the calls are left out, as they can hold secrets.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class ThrowableContext
{
    /** A call that repeats itself without end would otherwise write thousands of them on one line. */
    private const int MAX_CALLS = 50;

    /** What PHP leaves out of a call: the file of one of its own functions, the class of a plain function. */
    private const array MISSING = ['file' => '[internal]', 'line' => 0, 'class' => '', 'type' => ''];

    /**
     * @return array<string, string|list<string>> `previous` is there only for an error that another one caused
     */
    public static function of(Throwable $error): array
    {
        $previous = self::previous($error);

        return ['class' => $error::class, 'message' => self::message($error), 'at' => self::place($error)]
            + ($previous === [] ? [] : ['previous' => $previous])
            + ['trace' => self::trace($error)];
    }

    public static function summary(Throwable $error): string
    {
        return $error::class . ': ' . self::message($error);
    }

    /**
     * The message, without the values of the rows that a database quotes in it: they belong to the clients.
     */
    public static function message(Throwable $error): string
    {
        return SqlMessage::masked($error->getMessage());
    }

    /**
     * @return list<string> the calls that led to the error, the last one first, such as `src/Shop.php:12 Shop->price`;
     *                      past the limit, how many more there are
     */
    public static function trace(Throwable $error): array
    {
        $calls = $error->getTrace();
        $more = count($calls) - self::MAX_CALLS;

        return [
            ...array_map(self::call(...), array_slice($calls, 0, self::MAX_CALLS)),
            ...($more > 0 ? [sprintf('%d more calls', $more)] : []),
        ];
    }

    /**
     * @param array{function: string, line?: int, file?: string, class?: class-string, type?: '->'|'::'} $call
     */
    private static function call(array $call): string
    {
        ['file' => $file, 'line' => $line, 'class' => $class, 'type' => $type] = $call + self::MISSING;

        return sprintf('%s:%d %s%s%s', $file, $line, $class, $type, $call['function']);
    }

    private static function place(Throwable $error): string
    {
        return $error->getFile() . ':' . $error->getLine();
    }

    /**
     * @return list<string> the errors that caused this one, the closest first
     */
    private static function previous(Throwable $error): array
    {
        $causes = [];

        while (($error = $error->getPrevious()) !== null) {
            $causes[] = self::summary($error) . ' at ' . self::place($error);
        }

        return $causes;
    }
}
