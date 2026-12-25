<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Override;
use PDO;
use Pdo\Sqlite;

/**
 * SQLite under the name of a server, which tells the name of its database and keeps the scripts that it is given.
 */
final class ServerOnSqlite extends Sqlite
{
    /** @var list<string> */
    public array $scripts = [];

    /** What PostgreSQL says of a session that only reads: `on`, or `off` when it takes writes. */
    public string $readOnly = 'off';

    public function __construct(private readonly string $driver, string $database)
    {
        parent::__construct('sqlite::memory:');
        $this->createFunction('DATABASE', static fn(): string => $database);
        $this->createFunction('current_database', static fn(): string => $database);
        $this->createFunction('current_schema', static fn(): string => 'public');
        $this->createFunction('current_setting', fn(): string => $this->readOnly);
        $this->createFunction('format', static fn(string $script, string $name): string => str_replace(
            '%1$I',
            '"' . $name . '"',
            $script,
        ));
    }

    #[Override]
    public function exec(string $statement): int
    {
        $this->scripts[] = $statement;

        return 0;
    }

    #[Override]
    public function getAttribute(int $attribute): mixed
    {
        return $attribute === PDO::ATTR_DRIVER_NAME ? $this->driver : parent::getAttribute($attribute);
    }
}
