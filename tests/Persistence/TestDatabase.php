<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence;

use Orbel\Persistence\Connection;
use Orbel\Persistence\Database;
use Orbel\Persistence\DatabaseUrl;
use Orbel\Persistence\Mapping\Mappings;
use Orbel\Persistence\Migration\MigrationFolder;
use Orbel\Persistence\Migration\Migrations;
use Orbel\Persistence\Reads;
use Orbel\Persistence\ReadSide;
use Orbel\Persistence\Source;
use Orbel\Persistence\Transaction;

final readonly class TestDatabase
{
    public const string PROJECT = __DIR__ . '/Warehouse';

    public Connection $connection;

    public Transaction $transaction;

    public Database $database;

    public ReadSide $readSide;

    private function __construct(public string $address, ?self $copy = null)
    {
        $this->connection = new Connection(DatabaseUrl::engine('DATABASE_URL', $address, []));
        $this->transaction = new Transaction($this->connection);
        $this->database = new Database($this->transaction, new Mappings());
        $this->readSide = new ReadSide($this->connection, $copy->connection ?? $this->connection, $this->transaction);
    }

    /** `DATABASES` names the servers of the tests. Without it, they run on SQLite. */
    public static function empty(string $server): self
    {
        $name = 'test_' . bin2hex(random_bytes(6));

        if ($server === 'sqlite:') {
            $file = sys_get_temp_dir() . "/{$name}.db";
            touch($file);

            return new self("sqlite:{$file}");
        }

        $pdo = DatabaseUrl::engine('DATABASES', $server, [])->open();
        $pdo->exec(str_starts_with($server, 'mysql') ? 'SET SESSION TRANSACTION READ WRITE' : 'SELECT 1');
        $pdo->exec("CREATE DATABASE {$name}");

        return new self(dirname($server) . "/{$name}");
    }

    public static function unreachable(): self
    {
        return new self('postgresql://ann:secret@127.0.0.1:1/shop');
    }

    public static function withCrates(string $server): self
    {
        $made = self::empty($server);
        Migrations::of($made->connection, self::folders())->run(static function (): void {});

        return $made;
    }

    /** @return list<MigrationFolder> */
    public static function folders(): array
    {
        return [
            MigrationFolder::ofTheKernel(),
            MigrationFolder::ofTheFeatures(),
            MigrationFolder::ofTheProject(self::PROJECT),
        ];
    }

    /** @return iterable<string, array{string}> */
    public static function servers(): iterable
    {
        foreach (explode(' ', getenv()['DATABASES'] ?? 'sqlite:') as $server) {
            yield (string) strstr($server, ':', true) => [$server];
        }
    }

    public function prepare(string $sql): self
    {
        $this->connection->migrate(fn() => $this->connection->script($sql));

        return $this;
    }

    public function withCopy(self $copy): self
    {
        return new self($this->address, $copy);
    }

    public function again(): self
    {
        return new self($this->address);
    }

    public function reads(?Source $source = null): Reads
    {
        return new Reads($source ?? $this->readSide, $this->connection->engine, new Mappings());
    }
}
