<?php

declare(strict_types=1);

namespace Orbel\Tests\Contracts;

use Orbel\Cache\BoundedCounter;
use Orbel\Cache\CounterFullException;
use Orbel\Cache\DatabaseCounter;
use Override;

/**
 * The counts in the database, the same on each engine.
 */
abstract class CounterContract extends SqlTestCase
{
    /** A window that no test outlasts: it ends in 2286. */
    private const int WINDOW = 10_000_000_000;

    protected DatabaseCounter $counter;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->database->runScript(
            'CREATE TABLE counters (id VARCHAR(64) PRIMARY KEY, hits BIGINT NOT NULL, expires_at BIGINT NOT NULL)',
        );
        $this->counter = new DatabaseCounter($this->database);
    }

    public function testEachKeyHasItsCount(): void
    {
        $key = str_repeat('a long key', 30);

        self::assertSame([1, 2, 1, 3], array_map(
            fn(string $name): int => $this->counter->increment($name, 60),
            [$key, $key, 'other', $key],
        ));
    }

    public function testACountWhoseTimeIsOverStartsAgainAndLastsItsNewTime(): void
    {
        $this->counter->increment('a', 60);
        $this->database->run('UPDATE counters SET expires_at = ?', [time()]);

        self::assertSame([1, 2], [$this->counter->increment('a', 60), $this->counter->increment('a', 60)]);
    }

    public function testOnlyTheRowsWhoseTimeIsOverAreDeleted(): void
    {
        $this->counter->increment('new', 60);
        $kept = $this->database->select('SELECT id FROM counters ORDER BY id');
        $this->counter->increment('old', 0);
        $this->counter->deleteExpired();

        self::assertSame($kept, $this->database->select('SELECT id FROM counters ORDER BY id'));
        self::assertSame(2, $this->counter->increment('new', 60));
    }

    public function testAFamilyTakesABoundedNumberOfNewKeysAndCountsThoseItHasToTheirEnd(): void
    {
        $this->counter->increment('client.1', self::WINDOW);
        $this->database->run('UPDATE counters SET hits = ? WHERE hits = 1', [BoundedCounter::KEYS - 1]);
        self::assertSame(1, $this->counter->increment('client.2', self::WINDOW));
        $rows = $this->database->select('SELECT id FROM counters');

        foreach (['client.3', 'client.4'] as $key) {
            try {
                $this->counter->increment($key, self::WINDOW);
                self::fail('The family should be full.');
            } catch (CounterFullException $error) {
                self::assertSame('The counter has 10000 keys already.', $error->getMessage());
            }
        }

        self::assertCount(count($rows), $this->database->select('SELECT id FROM counters'));
        self::assertSame(2, $this->counter->increment('client.2', self::WINDOW));
        self::assertSame(1, $this->counter->increment('network.1', self::WINDOW));
    }
}
