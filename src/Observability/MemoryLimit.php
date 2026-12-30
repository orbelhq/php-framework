<?php

declare(strict_types=1);

namespace Orbel\Observability;

use InvalidArgumentException;
use RuntimeException;

/**
 * The memory that the whole program can take: the one that is given, or the one of its container (M1).
 *
 * @internal
 */
final readonly class MemoryLimit
{
    private const array BYTES = ['MB' => 1_048_576, 'GB' => 1_073_741_824];

    /** Without a limit, the first version of the control groups gives a number that no machine has. */
    private const int NO_LIMIT = 1_152_921_504_606_846_976;

    /** Where the second version of the control groups writes it, then the first one. */
    private const array FILES = ['memory.max', 'memory/memory.limit_in_bytes'];

    private function __construct(private ?int $bytes) {}

    /** @param string $groups the folder where Linux shows the limits of a container */
    public static function of(string $given, string $groups = '/sys/fs/cgroup'): self
    {
        return new self($given === '' ? self::ofTheContainer($groups) : self::read($given));
    }

    /** One request or one job never takes more than half: PHP stops it, and the others go on. */
    public function apply(): void
    {
        if ($this->bytes === null) {
            return;
        }

        $half = intdiv($this->bytes, 2);

        if ($half < memory_get_usage(true)) {
            throw new RuntimeException('The program already uses half of its memory limit. Give it a larger one (M1).');
        }

        ini_set('memory_limit', (string) $half);
    }

    /** @return array<string, int> */
    public function fields(): array
    {
        return $this->bytes === null ? [] : ['memory_limit_bytes' => $this->bytes];
    }

    private static function read(string $given): int
    {
        if (preg_match('/\A([1-9]\d{0,5})(MB|GB)\z/', $given, $part) !== 1) {
            throw new InvalidArgumentException("MEMORY_LIMIT is written 256MB or 2GB, not \"{$given}\" (M1).");
        }

        return (int) $part[1] * self::BYTES[$part[2]];
    }

    private static function ofTheContainer(string $groups): ?int
    {
        $file = array_find(self::FILES, static fn(string $name): bool => is_readable("{$groups}/{$name}"));
        $bytes = $file === null ? false : filter_var(file_get_contents("{$groups}/{$file}"), FILTER_VALIDATE_INT);

        return is_int($bytes) && $bytes < self::NO_LIMIT ? $bytes : null;
    }
}
