<?php

declare(strict_types=1);

namespace Orbel\Observability\Logging;

/**
 * What stopped a request without an exception.
 *
 * @internal
 */
final class FatalErrorFields
{
    private const int FATAL = E_ERROR | E_CORE_ERROR | E_COMPILE_ERROR;

    /**
     * @param ?array{type: int, message: string, file: string, line: int, ...} $last what `error_get_last` gives
     * @return array{'exception.type': string, 'exception.message': string, 'exception.stacktrace'?: string}
     */
    public static function of(?array $last): array
    {
        if ($last === null || ($last['type'] & self::FATAL) === 0) {
            return ['exception.type' => 'exit', 'exception.message' => 'The code called exit() during a request.'];
        }

        return [
            'exception.type' => 'fatal',
            // PHP adds the values of the calls there, when nobody caught an exception.
            'exception.message' => explode("\nStack trace:", $last['message'], 2)[0],
            'exception.stacktrace' => "{$last['file']}:{$last['line']}",
        ];
    }
}
