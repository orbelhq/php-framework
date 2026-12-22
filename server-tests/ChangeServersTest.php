<?php

declare(strict_types=1);

namespace Orbel\ServerTests;

use Closure;
use DateTimeImmutable;
use Orbel\Config\Env;
use Orbel\Data\Model;
use Orbel\Data\SqlTable;
use Orbel\Data\Storage;
use Orbel\Database\Database;
use Orbel\Http\HttpException;
use Orbel\Tests\Fixtures\CancelWorker;
use Orbel\Tests\Fixtures\Processes;
use Override;
use PDOException;
use PHPUnit\Framework\TestCase;

/**
 * Table::change() on a real PostgreSQL or MySQL server: the row stays locked while the function runs.
 * `vendor/bin/phpunit server-tests`
 */
final class ChangeServersTest extends TestCase
{
    /** The error of MySQL when a lock is not given before `innodb_lock_wait_timeout`. */
    private const int MYSQL_LOCK_WAIT_TIMEOUT = 1205;

    private Database $db;

    private SqlTable $orders;

    #[Override]
    protected function setUp(): void
    {
        $this->db = self::database();
        $this->dropTables();
        $this->createTables();
        $this->orders = new SqlTable($this->db, 'orders');
        $this->orders->insertMany([['code' => 'A'], ['code' => 'B']]);
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->dropTables();
    }

    private function createTables(): void
    {
        $id = self::onMysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'SERIAL PRIMARY KEY';
        $columns = "code VARCHAR(20) NOT NULL UNIQUE, state VARCHAR(20) NOT NULL DEFAULT 'placed', paid TIMESTAMP NULL";
        $this->db->execute("CREATE TABLE orders (id {$id}, {$columns})");
        $order = 'order_id INT NOT NULL, FOREIGN KEY (order_id) REFERENCES orders (id)';
        $this->db->execute("CREATE TABLE order_lines (id {$id}, {$order})");
    }

    private function dropTables(): void
    {
        $this->db->execute('DROP TABLE IF EXISTS order_lines');
        $this->db->execute('DROP TABLE IF EXISTS orders');
    }

    public function testAChangeWritesTheRowAndGivesItBack(): void
    {
        $changed = $this->orders->change(1, static fn(): array => ['code' => 'A2']) ?? [];

        self::assertSame(['id' => 1, 'code' => 'A2'], array_intersect_key($changed, ['id' => 0, 'code' => 0]));
        self::assertSame('A2', $this->orders->find(1)['code'] ?? null);
    }

    public function testAnotherTransactionCannotLockTheRowWhileItChanges(): void
    {
        $other = self::database();
        $locked = static fn(): array => $other->select('SELECT * FROM orders WHERE id = 1 FOR UPDATE NOWAIT');

        // PostgreSQL answers 55P03, MySQL 3572: the row is locked, and NOWAIT asks not to wait for it.
        $this->expectException(PDOException::class);
        $this->expectExceptionMessageMatches('/55P03|3572/');

        $this->orders->change(1, static fn(): array => ['code' => count($other->transaction($locked))]);
    }

    /**
     * PostgreSQL lets a row that refers to the order in while the order changes; MySQL makes it wait for the change.
     */
    public function testARowThatRefersToTheChangingOrderWaitsOnMysqlOnly(): void
    {
        $other = self::database();
        [$timeout, $expected] = self::onMysql()
            ? ['SET innodb_lock_wait_timeout = 1', 'waited']
            : ['SET lock_timeout = 1000', 'inserted'];
        $other->execute($timeout);

        $line = $this->orders->change(1, static fn(): array => ['code' => self::lineOf($other)]);

        self::assertSame($expected, $line['code'] ?? null);
    }

    public function testAUniqueValueTakenAlreadyIsAConflict(): void
    {
        $this->expectExceptionObject(new HttpException(409, SqlTable::CONFLICT));

        $this->orders->change(1, static fn(): array => ['code' => 'B']);
    }

    public function testAnIdBeyondItsColumnIsNoRow(): void
    {
        self::assertNull($this->orders->change(9_999_999_999, static fn(): array => ['code' => 'C']));
    }

    public function testOneOfManyWorkersAtOnceCancelsTheOrder(): void
    {
        self::assertSame([0, 9, 9, 9, 9, 9, 9, 9], Processes::exits(CancelWorker::command(''), 8));
    }

    public function testADateOfAModelIsTheSameInstantOnceStored(): void
    {
        $orders = new OrderRepository(new Storage(sys_get_temp_dir(), fn(): Database => $this->db));
        $paid = new DateTimeImmutable('2026-12-19T10:30:00+02:00');
        $change = static fn(Order $order): Order => Model::make(Order::class, ['paid' => $paid] + (array) $order);

        $this->inParis(static fn(): ?int => $orders->change(1, $change)->paid?->getTimestamp());
        $stored = $this->inParis(static fn(): ?int => $orders->get(1)->paid?->getTimestamp());

        self::assertSame($paid->getTimestamp(), $stored);
    }

    /**
     * Runs the work with PHP in the time of Paris, and MySQL too: MySQL reads an offset in the timezone of its
     * session, which must be the one of PHP, +01:00 in Paris in December.
     *
     * @param Closure(): ?int $work
     */
    private function inParis(Closure $work): ?int
    {
        $this->db->execute(self::onMysql() ? "SET time_zone = '+01:00'" : "SET TIME ZONE 'Europe/Paris'");
        $zone = date_default_timezone_get();
        date_default_timezone_set('Europe/Paris');

        try {
            return $work();
        } finally {
            date_default_timezone_set($zone);
        }
    }

    private static function onMysql(): bool
    {
        return getenv('DB_CONNECTION') === 'mysql';
    }

    /**
     * Inserts a line of the order 1 from another connection.
     */
    private static function lineOf(Database $other): string
    {
        try {
            $other->insert('order_lines', ['order_id' => 1]);

            return 'inserted';
        } catch (PDOException $error) {
            return self::waited($error);
        }
    }

    /**
     * `waited` for the error of a lock that MySQL did not give in time, which any other error is not.
     */
    private static function waited(PDOException $error): string
    {
        return ($error->errorInfo[1] ?? null) === self::MYSQL_LOCK_WAIT_TIMEOUT ? 'waited' : throw $error;
    }

    private static function database(): Database
    {
        return Database::fromEnv(new Env(getenv()));
    }
}
