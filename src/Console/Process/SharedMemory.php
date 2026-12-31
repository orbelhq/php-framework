<?php

declare(strict_types=1);

namespace Orbel\Console\Process;

use RuntimeException;

/**
 * The memory that the processes of a worker share, as the threads of a server do (B24, O20).
 *
 * @internal
 */
final class SharedMemory
{
    private const string FOLDERS = 'PHP_INI_SCAN_DIR';

    /** PHP only reads this setting when it starts, so the program takes its own place. */
    public static function open(): void
    {
        if (!apcu_enabled()) {
            self::startAgain(PHP_BINARY, self::environment(getenv()));
        }
    }

    /** @param array<string, string> $environment */
    public static function startAgain(string $program, array $environment): never
    {
        $given = $_SERVER['argv'] ?? null;
        $words = is_array($given) ? array_values(array_filter($given, is_string(...))) : [];

        pcntl_exec(
            $program,
            str_starts_with(basename($program), 'frankenphp') ? ['php-cli', ...$words] : $words,
            $environment,
        );

        throw new RuntimeException('The program does not start again: ' . pcntl_strerror(pcntl_get_last_error()));
    }

    /**
     * @param array<string, string> $given
     * @return array<string, string>
     */
    public static function environment(array $given): array
    {
        $before = $given[self::FOLDERS] ?? '';
        $ours = dirname(__DIR__, 3) . '/bin/shared-memory';

        if (str_contains($before, $ours)) {
            throw new RuntimeException('APCu stays off. Let PHP use it, with apc.enabled=1 (B24).');
        }

        // Nothing before the colon means the usual folder of PHP.
        return [...$given, self::FOLDERS => "{$before}:{$ours}"];
    }
}
