<?php

declare(strict_types=1);

namespace Orbel\Database;

use InvalidArgumentException;
use Orbel\Filesystem\Folders;
use Orbel\Filesystem\LocalPath;
use PDO;
use Pdo\Mysql;
use SensitiveParameter;

/**
 * The address of a database, `DATABASE_URL`:
 *
 * - `sqlite:storage/database.sqlite`, a file from the folder of the project, or `sqlite::memory:`;
 * - `postgres://user:password@host:5432/name`, with `?sslmode=verify-full&sslrootcert=ca.pem` for TLS;
 * - `mysql://user:password@host:3306/name`, with `?ssl-ca=ca.pem` for TLS.
 *
 * The user, the password and the name are percent-encoded, as in any URL.
 */
final readonly class DatabaseUrl
{
    /** The database of a project that names none. */
    public const string DEFAULT = 'sqlite:storage/database.sqlite';

    /** What ends the name of a database that the tests erase. */
    public const string TEST = '_test';

    private const string MEMORY = ':memory:';

    /** A server of PostgreSQL that left the network is given up after 20 seconds, instead of some 15 minutes. */
    private const string KEEPALIVE = ';keepalives_idle=5;keepalives_interval=5;keepalives_count=3'
        . ';tcp_user_timeout=20000';

    /** @var array<string, int|string> the parts of the URL of a server */
    private array $server;

    /** The file of SQLite, or `:memory:`; null for a server. */
    private ?string $file;

    /**
     * @param string $folder the folder that a relative path starts from, the one of the project
     *
     * @throws InvalidArgumentException when it is not one of the addresses above; the message never holds the URL,
     *     which may have a password
     */
    public function __construct(#[SensitiveParameter] string $url, private string $folder)
    {
        $this->file = str_starts_with($url, 'sqlite:') ? substr($url, strlen('sqlite:')) : null;
        $this->server = $this->file === null ? self::serverOf($url) : [];

        if ($this->file === '') {
            throw self::invalid();
        }
    }

    /**
     * The address of the database of the tests: in memory for SQLite, and `app_test` beside `app` on a server, with the
     * same user and the same options.
     */
    public static function forTests(#[SensitiveParameter] string $url): string
    {
        return str_starts_with($url, 'sqlite:')
            ? 'sqlite:' . self::MEMORY
            : (string) preg_replace('/^[^?#]+/', '$0' . self::TEST, $url);
    }

    public function connect(): PDO
    {
        return match (true) {
            $this->file !== null => $this->sqlite($this->file),
            $this->server['scheme'] === 'mysql' => $this->mysql(),
            default => $this->postgres(),
        };
    }

    /**
     * SQLite waits up to 5 seconds for another process that writes, and checks the foreign keys, as the servers do.
     */
    private function sqlite(string $file): PDO
    {
        if ($file !== self::MEMORY) {
            $file = $this->path($file);
            Folders::create(dirname($file), Folders::PRIVATE_FOLDER);
        }

        $pdo = PDO::connect('sqlite:' . $file);
        $pdo->exec('PRAGMA busy_timeout = 5000; PRAGMA foreign_keys = ON');
        WriteAheadLog::start($pdo);

        return $pdo;
    }

    /**
     * The server prepares each statement, as PostgreSQL does: PDO would otherwise write the values in the SQL itself.
     */
    private function mysql(): PDO
    {
        $authority = $this->option('ssl-ca');
        $tls = $authority === ''
            ? []
            : [Mysql::ATTR_SSL_CA => $this->path($authority), Mysql::ATTR_SSL_VERIFY_SERVER_CERT => true];

        return $this->open('mysql:charset=utf8mb4', 3306, $tls + [PDO::ATTR_EMULATE_PREPARES => false]);
    }

    private function postgres(): PDO
    {
        $mode = $this->option('sslmode');
        $authority = $this->option('sslrootcert');
        $authority = in_array($authority, ['', 'system'], true) ? $authority : $this->path($authority);
        $dsn = ($mode === '' ? '' : ';sslmode=' . self::part($mode))
            . ($authority === '' ? '' : ";sslrootcert='" . addcslashes(self::part($authority), "'\\") . "'");

        return $this->open('pgsql:' . ltrim($dsn . self::KEEPALIVE, ';'), 5432);
    }

    /**
     * @param array<int, mixed> $options
     */
    private function open(string $dsn, int $port, array $options = []): PDO
    {
        $name = self::part(rawurldecode(ltrim((string) $this->server['path'], '/')));
        $host = self::part((string) $this->server['host']);
        $address = sprintf('host=%s;port=%d;dbname=%s', $host, $this->server['port'] ?? $port, $name);

        return PDO::connect(
            rtrim($dsn, ';') . (str_ends_with($dsn, ':') ? '' : ';') . $address,
            rawurldecode((string) ($this->server['user'] ?? '')),
            rawurldecode((string) ($this->server['pass'] ?? '')),
            $options + [PDO::ATTR_TIMEOUT => 5],
        );
    }

    /**
     * @return array<string, int|string>
     */
    private static function serverOf(#[SensitiveParameter] string $url): array
    {
        $parts = parse_url($url);
        $server = is_array($parts) ? $parts + ['scheme' => '', 'host' => '', 'path' => ''] : throw self::invalid();
        $isKnown = in_array($server['scheme'], ['postgres', 'postgresql', 'mysql'], true);

        return $isKnown && $server['host'] !== '' && strlen($server['path']) > 1 ? $server : throw self::invalid();
    }

    private function option(string $name): string
    {
        parse_str((string) ($this->server['query'] ?? ''), $options);
        $value = $options[$name] ?? '';

        return is_string($value) ? $value : throw self::invalid();
    }

    /**
     * A value written in a DSN, where a `;` would start another setting, such as another host.
     */
    private static function part(string $value): string
    {
        return preg_match('/[;\x00-\x1f]/', $value) === 1 ? throw self::invalid() : $value;
    }

    private function path(string $path): string
    {
        return LocalPath::of($path, $this->folder) ?? throw self::invalid();
    }

    private static function invalid(): InvalidArgumentException
    {
        return new InvalidArgumentException(
            'DATABASE_URL must be sqlite:path, postgres://user:password@host/name or mysql://user:password@host/name.',
        );
    }
}
