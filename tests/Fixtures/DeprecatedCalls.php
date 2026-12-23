<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Closure;

/**
 * Runs a work that calls what is deprecated, and gives the messages that a project then reads.
 */
final class DeprecatedCalls
{
    /**
     * @param Closure(): mixed $work
     *
     * @return list<string>
     */
    public static function of(Closure $work): array
    {
        $messages = [];
        set_error_handler(static function (int $level, string $message) use (&$messages): bool {
            $messages[] = $message;

            return true;
        }, E_USER_DEPRECATED);

        try {
            $work();
        } finally {
            restore_error_handler();
        }

        return $messages;
    }
}
