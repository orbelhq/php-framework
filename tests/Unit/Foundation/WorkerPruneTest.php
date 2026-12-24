<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Foundation;

use Closure;
use Generator;
use Orbel\Cache\Cache;
use Orbel\Cache\DatabaseCounter;
use Orbel\Database\Database;
use Orbel\Database\ExpiredRows;
use Orbel\Database\Prunable;
use Orbel\Filesystem\Folders;
use Orbel\Foundation\Pruner;
use Orbel\Foundation\WorkerPrune;
use Orbel\Tests\Fixtures\CollectingLogger;
use Override;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A prune that is longer than what a worker gives it at once.
 */
final class WorkerPruneTest extends TestCase
{
    private string $folder;

    private CollectingLogger $logger;

    /** @var list<string> the stores that were pruned */
    private array $pruned = [];

    #[Override]
    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/orbel-prune-' . bin2hex(random_bytes(4));
        $this->logger = new CollectingLogger();
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->folder);
    }

    public function testALongPruneGoesOnAfterThePauseAndTheNextOneWaitsForItsTime(): void
    {
        $prune = $this->pruneOf($this->store('slow', 1_050_000), $this->store('second'));

        $next = $prune->after(0);
        self::assertSame(['slow'], $this->pruned());
        self::assertEqualsWithDelta(time() + 5, $next, 1);
        self::assertSame($next, $prune->after($next));

        self::assertEqualsWithDelta(time() + 300, $prune->after(0), 1);
        self::assertSame(['slow', 'second'], $this->pruned());
        self::assertSame([], $this->logger->lines);
    }

    public function testAPruneStopsBetweenTheBatchesOfATable(): void
    {
        $database = Database::open('sqlite::memory:', '');
        $database->runScript('CREATE TABLE counters (id TEXT PRIMARY KEY, hits INTEGER, expires_at INTEGER)');

        for ($id = 0; $id <= ExpiredRows::BATCH; $id++) {
            $database->run('INSERT INTO counters VALUES (?, 1, 1)', [$id]);
        }

        $pass = new Pruner(new Cache($this->folder), static fn(): array => [new DatabaseCounter($database)])->pass();

        self::assertTrue($pass->valid());
        self::assertCount(1, $database->select('SELECT id FROM counters'));
        $pass->next();
        self::assertFalse($pass->valid());
        self::assertSame([], $database->select('SELECT id FROM counters'));
    }

    public function testAPruneThatFailsIsLoggedOnceAndLeftToTheNextTime(): void
    {
        $failing = $this->store('failing', then: static fn(): never => throw new RuntimeException('Closed.'));
        $prune = $this->pruneOf($failing, $this->store('second'));

        self::assertEqualsWithDelta(time() + 300, $prune->after(0), 1);
        $prune->after(0);

        self::assertSame(['failing'], $this->pruned());
        self::assertSame(['error The cache could not be pruned: {message}'], $this->logger->lines);
    }

    /**
     * @return list<string>
     */
    private function pruned(): array
    {
        return $this->pruned;
    }

    private function pruneOf(Prunable ...$stores): WorkerPrune
    {
        $cache = new Cache($this->folder);

        return new WorkerPrune($cache, new Pruner($cache, static fn(): array => array_values($stores)), $this->logger);
    }

    /**
     * @param (Closure(): mixed)|null $then
     */
    private function store(string $name, int $microseconds = 0, ?Closure $then = null): Prunable
    {
        $delete = function () use ($name, $microseconds, $then): void {
            $this->pruned[] = $name;
            usleep($microseconds);
            $then?->__invoke();
        };

        return new readonly class ($delete) implements Prunable {
            /**
             * @param Closure(): void $delete
             */
            public function __construct(private Closure $delete) {}

            #[Override]
            public function pruning(): Generator
            {
                ($this->delete)();

                yield;
            }
        };
    }
}
