<?php

declare(strict_types=1);

namespace Orbel\Database;

use Orbel\Config\Env;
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
    /**
     * @param array<int, mixed> $options
     */
    private function __construct(public string $dsn, public array $options) {}

    public static function fromEnv(Env $env): self
    {
        $driver = $env->get('DB_CONNECTION', 'sqlite');

        return match ($driver) {
            'sqlite' => new self('sqlite:' . $env->path('DB_DATABASE'), []),
            'mysql' => self::mysql($env),
            'pgsql', 'postgres' => self::pgsql($env),
            default => throw new DatabaseException(
                sprintf('Unknown DB_CONNECTION "%s": use sqlite, mysql or pgsql.', $driver),
            ),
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

        return new self($dsn . self::pgsqlTls($mode, self::part('DB_SSL_CA', $env->path('DB_SSL_CA'))), []);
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
        return ($mode === '' ? '' : ';sslmode=' . $mode) . ($ca === '' ? '' : ';sslrootcert=' . $ca);
    }

    /**
     * @return array<int, mixed>
     */
    private static function mysqlTls(string $ca): array
    {
        // Without the pdo_mysql extension the class is missing, and PDO refuses the connection anyway.
        if (!class_exists(Mysql::class)) {
            return [];
        }

        return [Mysql::ATTR_SSL_CA => $ca, Mysql::ATTR_SSL_VERIFY_SERVER_CERT => true];
    }
}
