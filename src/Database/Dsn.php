<?php

declare(strict_types=1);

namespace Orbel\Database;

use Orbel\Config\Env;
use Orbel\Filesystem\Folders;
use Pdo\Mysql;

/**
 * The PDO data source and options read from `.env`: `DB_CONNECTION` (sqlite, mysql, pgsql or postgres), `DB_HOST`,
 * `DB_PORT` and `DB_DATABASE`. TLS to a database server on another machine is off by default and turned on with
 * `DB_SSL_MODE` (PostgreSQL: `require`, `verify-ca`, `verify-full`...) and `DB_SSL_CA`, the certificate authority
 * that signed the server certificate (PostgreSQL and MySQL; MySQL then checks the server certificate).
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Dsn
{
    /** The driver of a project that names none in `DB_CONNECTION`. */
    private const string SQLITE = 'sqlite';

    private const string MEMORY = ':memory:';

    /** The `DB_SSL_CA` that PostgreSQL reads as the authorities that the system trusts. */
    private const string SYSTEM = 'system';

    /** The SQLite file of a project that names none, in the folder of `STORAGE_PATH`. */
    private const string FILE = 'database.sqlite';

    /**
     * @param array<int, mixed> $options
     */
    private function __construct(public string $dsn, public array $options) {}

    public static function fromEnv(Env $env): self
    {
        $driver = self::driver($env);
        $drivers = [
            self::SQLITE => self::sqlite(...),
            'mysql' => self::mysql(...),
            'pgsql' => self::pgsql(...),
            'postgres' => self::pgsql(...),
        ];
        $connect = $drivers[$driver] ?? throw new DatabaseException(
            sprintf('Unknown DB_CONNECTION "%s": use sqlite, mysql or pgsql.', $driver),
        );

        return $connect($env);
    }

    /**
     * Creates the folder of the SQLite file, as the JSON storage creates the folder of its files, before the
     * connection opens it.
     *
     * @throws \Orbel\Filesystem\FilesystemException when it cannot be created
     */
    public static function createFolder(Env $env): void
    {
        if (self::driver($env) === self::SQLITE) {
            Folders::create(dirname(self::sqliteFile($env)), Folders::PRIVATE_FOLDER);
        }
    }

    private static function driver(Env $env): string
    {
        return $env->get('DB_CONNECTION', self::SQLITE);
    }

    private static function sqlite(Env $env): self
    {
        return new self('sqlite:' . self::sqliteFile($env), []);
    }

    /**
     * The file of `DB_DATABASE`, from the project folder when it is relative; `database.sqlite` of the folder of
     * `STORAGE_PATH` without one; or `:memory:`, a database of its own for each connection.
     */
    private static function sqliteFile(Env $env): string
    {
        return match ($env->get('DB_DATABASE')) {
            self::MEMORY => self::MEMORY,
            '' => $env->storage() . '/' . self::FILE,
            default => $env->path('DB_DATABASE'),
        };
    }

    private static function mysql(Env $env): self
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $env->host('DB_HOST', '127.0.0.1'),
            $env->int('DB_PORT', 3306),
            self::part('DB_DATABASE', $env->get('DB_DATABASE')),
        );
        $ca = $env->path('DB_SSL_CA');

        return new self($dsn, $ca === '' ? [] : self::mysqlTls($ca));
    }

    private static function pgsql(Env $env): self
    {
        $host = $env->host('DB_HOST', '127.0.0.1');
        $database = self::part('DB_DATABASE', $env->get('DB_DATABASE'));
        $dsn = sprintf('pgsql:host=%s;port=%d;dbname=%s', $host, $env->int('DB_PORT', 5432), $database);
        $mode = self::part('DB_SSL_MODE', $env->get('DB_SSL_MODE'));

        return new self($dsn . self::pgsqlTls($mode, self::pgsqlAuthority($env)), []);
    }

    /**
     * The file of `DB_SSL_CA`, from the project folder when it is relative, or `system` as it is written.
     */
    private static function pgsqlAuthority(Env $env): string
    {
        return $env->get('DB_SSL_CA') === self::SYSTEM ? self::SYSTEM : $env->path('DB_SSL_CA');
    }

    /**
     * A value written in the DSN: a `;` or whitespace would add a setting of its own, such as another host.
     *
     * @throws DatabaseException when it holds one
     */
    private static function part(string $name, string $value): string
    {
        if (preg_match('/[;\s]/', $value) === 1) {
            throw new DatabaseException(sprintf('%s cannot hold a ";" or whitespace: "%s".', $name, $value));
        }

        return $value;
    }

    private static function pgsqlTls(string $mode, string $ca): string
    {
        return ($mode === '' ? '' : ';sslmode=' . $mode) . ($ca === '' ? '' : ';sslrootcert=' . self::quoted($ca));
    }

    /**
     * A file in quotes, as PostgreSQL reads them, so that the folder of the project may hold a space. PDO replaces
     * every `;` with a space, also inside the quotes.
     *
     * @throws DatabaseException when it holds a `;`
     */
    private static function quoted(string $file): string
    {
        if (str_contains($file, ';')) {
            throw new DatabaseException(sprintf('DB_SSL_CA cannot hold a ";": "%s".', $file));
        }

        return "'" . addcslashes($file, "'\\") . "'";
    }

    /**
     * @return array<int, mixed>
     */
    private static function mysqlTls(string $ca): array
    {
        return [Mysql::ATTR_SSL_CA => $ca, Mysql::ATTR_SSL_VERIFY_SERVER_CERT => true];
    }
}
