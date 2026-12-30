<?php

declare(strict_types=1);

namespace Orbel\Persistence\Engine;

use Closure;
use LogicException;
use Orbel\Persistence\Backup\Backup;
use Orbel\Persistence\Backup\MySqlBackup;
use Orbel\Persistence\DatabaseUrl;
use Orbel\Persistence\Failure;
use Orbel\Persistence\Isolation;
use Orbel\Persistence\PageCursor;
use Orbel\Persistence\Statement;
use Override;
use PDO;
use Pdo\Mysql as Driver;
use RuntimeException;

/** @internal */
final readonly class MySql implements Engine
{
    /** On the server, then for this account. */
    private const array TOO_MANY_CONNECTIONS = [1040, 1203];

    /** As PostgreSQL does: a statement sees what is stored when it starts, and a wrong value is refused. */
    private const string LIMITS = <<<'SQL'
        SET SESSION time_zone = '+00:00', transaction_isolation = 'READ-COMMITTED',
        innodb_lock_wait_timeout = 5, lock_wait_timeout = 5, lc_messages = 'en_US',
        sql_mode = 'TRADITIONAL,NO_BACKSLASH_ESCAPES,ANSI_QUOTES,ONLY_FULL_GROUP_BY'
        SQL;

    /** Compares a text letter by letter, as the two others do. */
    private const string COLLATION = 'utf8mb4_0900_bin';

    /** MySQL shares the names of its locks between all its databases, and takes 64 characters. */
    private const string LOCK = "CONCAT('orbel ', SHA1(DATABASE()))";

    private const string OLDEST = '8.4.0';

    /** So that MySQL itself ends a statement, before PHP stops to listen to it. */
    private const int MARGIN = 2;

    public function __construct(private DatabaseUrl $address, private int $seconds = self::STATEMENT_SECONDS) {}

    #[Override]
    public function name(): string
    {
        return 'mysql';
    }

    #[Override]
    public function withStatementLimit(int $seconds): self
    {
        return new self($this->address, $seconds);
    }

    #[Override]
    public function open(): OpenConnection
    {
        // The driver keeps the limit that it finds here for the whole connection.
        ini_set('mysqlnd.net_read_timeout', (string) ($this->seconds + self::MARGIN));
        $dsn = "mysql:host={$this->address->host};port={$this->address->port};dbname={$this->address->name}"
            . ';charset=utf8mb4';
        $credentials = $this->address->credentials;
        $options = [
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 2,
            Driver::ATTR_FOUND_ROWS => true,
            Driver::ATTR_MULTI_STATEMENTS => false,
        ] + $this->encryption();
        $open = static fn(): PDO => new PDO($dsn, $credentials->user, $credentials->password, $options);
        $server = PdoConnection::open($open);
        self::refuseMariaDb(ScalarQuery::value($server, 'SELECT version()'));
        $server->run('SET NAMES utf8mb4 COLLATE ' . self::COLLATION);
        $server->run(self::LIMITS);
        $server->run('SET SESSION max_execution_time = ' . $this->seconds * 1_000);
        $server->run('SET SESSION TRANSACTION READ ONLY');

        return $server;
    }

    #[Override]
    public function begin(Isolation $isolation): array
    {
        return match ($isolation) {
            Isolation::ReadCommitted => ['START TRANSACTION READ WRITE'],
            Isolation::Serializable => ['SET TRANSACTION ISOLATION LEVEL SERIALIZABLE', 'START TRANSACTION READ WRITE'],
            Isolation::RepeatableRead => [
                'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ',
                'START TRANSACTION READ ONLY',
            ],
        };
    }

    #[Override]
    public function read(OpenConnection $server, Closure $work): mixed
    {
        return $work();
    }

    /** MySQL reads all the equal lines for `(column, id) > (?, ?)`. */
    #[Override]
    public function after(string $column, string $side, PageCursor $last): Statement
    {
        $sql = "(({$column} = ? AND id {$side} ?) OR {$column} {$side} ?)";

        return Statement::of($sql, [$last->value, $last->id, $last->value]);
    }

    #[Override]
    public function currentTime(): string
    {
        return 'UTC_TIMESTAMP(3)';
    }

    #[Override]
    public function forUpdate(): string
    {
        return ' FOR UPDATE';
    }

    #[Override]
    public function forUpdateSkipLocked(): string
    {
        return ' FOR UPDATE SKIP LOCKED';
    }

    #[Override]
    public function insertOrIgnore(string $insert): string
    {
        return (string) preg_replace('/\AINSERT\b/', 'INSERT IGNORE', $insert);
    }

    #[Override]
    public function unsafeReason(OpenConnection $server): string
    {
        $version = ScalarQuery::value($server, 'SELECT version()');
        $flushes = ScalarQuery::value($server, 'SELECT @@innodb_flush_log_at_trx_commit');

        return match (true) {
            version_compare($version, self::OLDEST, '<') => "MySQL {$version} is older than " . self::OLDEST . ' (D11)',
            $flushes !== '1' => 'innodb_flush_log_at_trx_commit is not 1, so it can lose what it said it stored (D8)',
            default => '',
        };
    }

    #[Override]
    public function canDropTables(OpenConnection $server): bool
    {
        $grants = $server->query(Statement::of('SHOW GRANTS', []))->firstColumn();

        return MySqlGrants::canDropTables(array_values(array_filter($grants, is_string(...))), $this->address->name);
    }

    #[Override]
    public function migrate(OpenConnection $server, Closure $work): void
    {
        $server->run('SET SESSION TRANSACTION READ WRITE');

        if (ScalarQuery::value($server, 'SELECT GET_LOCK(' . self::LOCK . ', 3600)') !== '1') {
            throw new RuntimeException('Another migrate has been running for an hour. Look at it first (L4).');
        }

        // This change waits for every open transaction and stops the reads behind it: only when it is needed.
        if (ScalarQuery::value($server, 'SELECT @@collation_database') !== self::COLLATION) {
            $server->run('ALTER DATABASE CHARACTER SET utf8mb4 COLLATE ' . self::COLLATION);
        }

        try {
            $work();
        } finally {
            ScalarQuery::value($server, 'SELECT RELEASE_LOCK(' . self::LOCK . ')');
            $server->run('SET SESSION TRANSACTION READ ONLY');
        }
    }

    #[Override]
    public function together(OpenConnection $server, Closure $work): void
    {
        $server->run('START TRANSACTION');
        $work();
        $server->run('COMMIT');
    }

    /** MySQL stores each change of a table alone, so the core counts them. */
    #[Override]
    public function steps(string $migration): array
    {
        $words = ['/\bTIMESTAMPTZ\b/', '/\bTEXT\b/', '/^\s*--.*$/m'];
        $adapted = (string) preg_replace($words, ['DATETIME', 'MEDIUMTEXT', ''], $migration);
        $statements = (array) preg_split('/;[ \t]*(?:--[^\n]*)?(?:\r?\n|\z)/', $adapted);
        $texts = array_map(static fn(mixed $one): string => trim((string) $one), $statements);

        return array_values(array_filter($texts, static fn(string $one): bool => $one !== ''));
    }

    #[Override]
    public function backup(): Backup
    {
        return new MySqlBackup($this, $this->address);
    }

    #[Override]
    public function isTemporary(SqlError $error): bool
    {
        $isLost = $this->failure($error) === Failure::ConnectionLost && !$error->isAboutEncryption();

        return $isLost || in_array($error->number, self::TOO_MANY_CONNECTIONS, true);
    }

    #[Override]
    public function failure(SqlError $error): Failure
    {
        return match ($error->number) {
            1062 => Failure::Duplicate,
            1146 => Failure::MissingTable,
            1213 => Failure::Deadlock,
            1292, 1525 => Failure::WrongValue,
            1205, 3572 => Failure::LockTimeout,
            1053, 2002, 2003, 2006, 2013, 4031 => Failure::ConnectionLost,
            default => Failure::Other,
        };
    }

    #[Override]
    public function key(OpenConnection $server, SqlError $error): string
    {
        return preg_match("/ for key '(?:\w+\.)?(\w+)'\z/", $error->sentence, $found) === 1 ? $found[1] : '';
    }

    /** It does not know all the settings of MySQL, so this comes before them. */
    public static function refuseMariaDb(string $version): void
    {
        if (str_contains($version, 'MariaDB')) {
            throw new LogicException('This database cannot be used: MariaDB is not MySQL (D11).');
        }
    }

    /** @return string the file of the authorities that this machine trusts */
    public static function authorities(): string
    {
        return openssl_get_cert_locations()['default_cert_file'] ?? '';
    }

    /** @return array<int, bool|string> */
    private function encryption(): array
    {
        return $this->address->isPrivate ? [] : [
            Driver::ATTR_SSL_CA => self::authorities(),
            Driver::ATTR_SSL_VERIFY_SERVER_CERT => true,
        ];
    }
}
