<?php

declare(strict_types=1);

namespace Orbel\Jobs;

use Closure;
use LogicException;

/** @internal */
final class JobCollector
{
    /** `Listen::to(…)` is a whole instruction, so a job finds here the file that is open. */
    private static ?self $open = null;

    /** @var list<DeclaredJob> */
    private array $jobs = [];

    private function __construct(public readonly string $domain) {}

    /**
     * @param Closure(): mixed $file
     * @param string $domain the folder of `src/` that holds the file
     * @return non-empty-list<DeclaredJob>
     */
    public static function in(Closure $file, string $name, string $domain): array
    {
        $reading = new self($domain);
        self::$open = $reading;

        try {
            $file();
        } finally {
            self::$open = null;
        }

        return $reading->jobs !== [] ? $reading->jobs : throw new LogicException(
            "{$name} declares nothing. Write a line, such as Listen::to('OrderPlaced', WriteReceipt::class) "
            . "or Schedule::daily('03:00', ArchiveReceipt::class), or delete the file (F1).",
        );
    }

    /**
     * @template T of DeclaredJob
     * @param class-string<T> $kind
     * @param non-empty-list<DeclaredJob> $jobs
     * @return non-empty-list<T>
     */
    public static function only(string $kind, array $jobs, string $name): array
    {
        return array_map(static fn(DeclaredJob $job): DeclaredJob => $job instanceof $kind
            ? $job
            : throw new LogicException(
                "{$name}: a listener is in a file <Name>Listeners.php, and a schedule in <Name>Schedules.php (F1).",
            ), $jobs);
    }

    public static function opened(string $action): self
    {
        return self::$open ?? throw new LogicException(
            "{$action}: a listener is declared in src/<Domain>/EntryPoints/<Name>Listeners.php, "
            . 'and a schedule in <Name>Schedules.php. The core reads them at the start (F1).',
        );
    }

    public function add(DeclaredJob $job): void
    {
        $this->jobs[] = $job;
    }
}
