<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence;

use Closure;
use Orbel\Application\ViewFields;
use Orbel\Domain\ValueFields;
use Orbel\Files\ActionFiles;
use Orbel\Files\StoredFiles;
use Orbel\Observability\Metrics\Metrics;
use Orbel\Persistence\Connection\Connection;
use Orbel\Persistence\Connection\DatabaseCheck;
use Orbel\Persistence\Connection\DatabaseUrl;
use Orbel\Persistence\Connection\ReadSide;
use Orbel\Persistence\Database;
use Orbel\Persistence\Mapping\Mappings;
use Orbel\Persistence\Migration\MigrationFolder;
use Orbel\Persistence\Migration\Migrations;
use Orbel\Persistence\Migration\TableModel;
use Orbel\Persistence\Reads;
use Orbel\Persistence\Source;
use Orbel\Persistence\Transaction\Transaction;
use Orbel\Testing\MemoryFileStore;

final readonly class TestDatabase
{
    public const string PROJECT = __DIR__ . '/Warehouse';

    public Connection $connection;

    public Transaction $transaction;

    public Database $database;

    public ReadSide $readSide;

    public SentEvents $sent;

    public MemoryFileStore $fileStore;

    public StoredFiles $files;

    public ActionFiles $actionFiles;

    private function __construct(public string $address, ?self $copy = null)
    {
        $this->connection = new Connection(DatabaseUrl::engine('DATABASE_URL', $address, []), Metrics::ofTheProgram());
        $this->transaction = new Transaction($this->connection);
        $this->sent = new SentEvents();
        $this->fileStore = new MemoryFileStore();
        $this->files = new StoredFiles($this->transaction, $this->fileStore);
        $this->actionFiles = new ActionFiles($this->files);
        $this->database = new Database($this->transaction, self::mappings(), $this->sent, $this->files);
        $this->readSide = new ReadSide($this->connection, $copy->connection ?? $this->connection, $this->transaction);
    }

    /** `DATABASES` names the servers of the tests. Without it, they run on SQLite. */
    public static function empty(string $server): self
    {
        return self::named('test_' . bin2hex(random_bytes(6)), $server);
    }

    public static function withASpaceInItsName(string $server): self
    {
        return self::named('test_' . bin2hex(random_bytes(6)) . ' two', $server);
    }

    private static function named(string $name, string $server): self
    {
        if ($server === 'sqlite:') {
            $file = sys_get_temp_dir() . "/{$name}.db";
            touch($file);

            return new self("sqlite:{$file}");
        }

        $opened = DatabaseUrl::engine('DATABASES', $server, [])->open();
        $opened->run(str_starts_with($server, 'mysql') ? 'SET SESSION TRANSACTION READ WRITE' : 'SELECT 1');
        $opened->run("CREATE DATABASE \"{$name}\"");

        return new self(dirname($server) . '/' . rawurlencode($name));
    }

    public static function unreachable(): self
    {
        return new self('postgresql://ann:secret@127.0.0.1:1/shop');
    }

    /** A server without this database, or a file that holds something else. */
    public static function refused(string $server): self
    {
        $base = self::empty($server);

        if ($server === 'sqlite:') {
            file_put_contents(substr($base->address, strlen('sqlite:')), str_repeat('Not a database. ', 100));
        }

        return $server === 'sqlite:' ? $base : new self("{$base->address}_nowhere");
    }

    public static function withCrates(string $server): self
    {
        $made = self::empty($server);
        Migrations::of($made->connection, self::folder())->run(static function (): void {});

        return $made;
    }

    public static function folder(): MigrationFolder
    {
        return new MigrationFolder(self::PROJECT, TableModel::cases(), []);
    }

    public function check(): DatabaseCheck
    {
        $migrations = Migrations::of($this->connection, self::folder());

        return new DatabaseCheck($this->connection, $this->readSide, $migrations);
    }

    /** @return iterable<string, array{string}> */
    public static function servers(): iterable
    {
        foreach (explode(' ', getenv()['DATABASES'] ?? 'sqlite:') as $server) {
            yield (string) strstr($server, ':', true) => [$server];
        }
    }

    /** In the time of the database, as SQL writes it. */
    public function hoursAgo(int $hours): string
    {
        $now = $this->transaction->run($this->transaction->currentTime(...));

        return $now->modify("-{$hours} hours")->format('Y-m-d H:i:s');
    }

    public function prepare(string $sql): self
    {
        $steps = $this->connection->engine->steps($sql);
        $this->connection->migrate(function () use ($steps): void {
            array_map($this->connection->script(...), $steps);
        });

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

    /**
     * Another program holds these lines during the work. SQLite has one writer, so there nobody holds them.
     *
     * @param Closure(): mixed $work
     */
    public function whileAnotherHolds(string $lines, Closure $work): void
    {
        if ($this->connection->engine->hasOneWriter()) {
            $work();

            return;
        }

        $other = $this->again()->transaction;
        $other->run(static function () use ($other, $lines, $work): void {
            $other->rowsForUpdate($lines);
            $work();
        });
    }

    public function reads(?Source $source = null): Reads
    {
        return new Reads($source ?? $this->readSide, $this->connection->engine, self::mappings());
    }

    private static function mappings(): Mappings
    {
        $files = glob(self::PROJECT . '/*.php');
        $names = array_map(static fn(string $file): string => basename($file, '.php'), $files === false ? [] : $files);
        $classes = array_map(static fn(string $name): string => __NAMESPACE__ . "\\Warehouse\\{$name}", $names);

        $classes = array_values(array_filter($classes, class_exists(...)));
        ValueFields::readAtTheStart($classes);
        ViewFields::readAtTheStart($classes);

        return new Mappings($classes);
    }
}
