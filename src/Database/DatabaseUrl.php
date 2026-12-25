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
    private const array KEEPALIVE = [
        'keepalives_idle' => '5',
        'keepalives_interval' => '5',
        'keepalives_count' => '3',
        'tcp_user_timeout' => '20000',
    ];

    /** How long a server may take to accept a connection, in seconds. */
    private const int CONNECT = 5;

    /** @var array<string, int|string> the parts of the URL of a server */
    private array $server;

    /** The file of SQLite, or `:memory:`; null for a server. */
    private ?string $file;

    /**
     * @param string $folder the folder that a relative path starts from, the one of the project
     * @param string $setting the setting that holds the address, for the messages
     *
     * @throws InvalidArgumentException when it is not one of the addresses above; the message never holds the URL,
     *     which may have a password
     */
    public function __construct(
        #[SensitiveParameter]
        string $url,
        private string $folder,
        private string $setting = 'DATABASE_URL',
    ) {
        $this->file = str_starts_with($url, 'sqlite:') ? substr($url, strlen('sqlite:')) : null;
        $this->server = $this->file === null ? $this->serverOf($url) : [];

        if ($this->file === '') {
            throw $this->invalid();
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

    /**
     * The address of a replica of this database, `DATABASE_READ_URL`: another server of the same kind.
     *
     * @throws InvalidArgumentException when it is not one
     */
    public function replica(#[SensitiveParameter] string $url): self
    {
        $replica = new self($url, $this->folder, 'DATABASE_READ_URL');

        return $replica->file === null && $replica->dialect() === $this->dialect()
            ? $replica
            : throw new InvalidArgumentException(
                'DATABASE_READ_URL must name a server of the same database as DATABASE_URL, PostgreSQL or MySQL.',
            );
    }

    private function dialect(): Dialect
    {
        return match (true) {
            $this->file !== null => Dialect::Sqlite,
            $this->server['scheme'] === 'mysql' => Dialect::Mysql,
            default => Dialect::Postgres,
        };
    }

    /**
     * @param int $wait how long PostgreSQL may take to answer a statement, in seconds
     */
    public function connect(int $wait): PDO|Driver
    {
        return match ($this->dialect()) {
            Dialect::Sqlite => $this->sqlite((string) $this->file),
            Dialect::Mysql => $this->mysql(),
            Dialect::Postgres => $this->postgres($wait),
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

        $address = vsprintf('mysql:charset=utf8mb4;host=%s;port=%s;dbname=%s', $this->place(3306));

        return PDO::connect($address, $this->user(), $this->password(), $tls + [
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => self::CONNECT,
        ]);
    }

    /**
     * @throws DatabaseException when PHP has not both extensions
     */
    private function postgres(int $wait): Driver
    {
        $authority = $this->option('sslrootcert');
        $authority = in_array($authority, ['', 'system'], true) ? $authority : $this->path($authority);
        $settings = [
            ...$this->place(5432),
            'user' => $this->user(),
            'password' => $this->password(),
            'sslmode' => $this->part($this->option('sslmode')),
            'sslrootcert' => $this->part($authority),
            'connect_timeout' => (string) self::CONNECT,
        ];

        if (!extension_loaded('pgsql') || !extension_loaded('sockets')) {
            throw new DatabaseException('PostgreSQL needs the extensions pgsql and sockets of PHP.');
        }

        $link = PostgresLink::open(array_diff($settings, ['']) + self::KEEPALIVE);

        return new PostgresDriver($link, $wait);
    }

    /**
     * @return array{host: string, port: string, dbname: string}
     */
    private function place(int $port): array
    {
        return [
            'host' => $this->part((string) $this->server['host']),
            'port' => (string) ($this->server['port'] ?? $port),
            'dbname' => $this->part(rawurldecode(ltrim((string) $this->server['path'], '/'))),
        ];
    }

    private function user(): string
    {
        return rawurldecode((string) ($this->server['user'] ?? ''));
    }

    private function password(): string
    {
        return rawurldecode((string) ($this->server['pass'] ?? ''));
    }

    /**
     * @return array<string, int|string>
     */
    private function serverOf(#[SensitiveParameter] string $url): array
    {
        $parts = parse_url($url);
        $server = is_array($parts) ? $parts + ['scheme' => '', 'host' => '', 'path' => ''] : throw $this->invalid();
        $isKnown = in_array($server['scheme'], ['postgres', 'postgresql', 'mysql'], true);

        return $isKnown && $server['host'] !== '' && strlen($server['path']) > 1 ? $server : throw $this->invalid();
    }

    private function option(string $name): string
    {
        parse_str((string) ($this->server['query'] ?? ''), $options);
        $value = $options[$name] ?? '';

        return is_string($value) ? $value : throw $this->invalid();
    }

    /**
     * A value written in a DSN, where a `;` would start another setting, such as another host.
     */
    private function part(string $value): string
    {
        return preg_match('/[;\x00-\x1f]/', $value) === 1 ? throw $this->invalid() : $value;
    }

    private function path(string $path): string
    {
        return LocalPath::of($path, $this->folder) ?? throw $this->invalid();
    }

    private function invalid(): InvalidArgumentException
    {
        return new InvalidArgumentException(
            $this->setting
                . ' must be sqlite:path, postgres://user:password@host/name or mysql://user:password@host/name.',
        );
    }
}
