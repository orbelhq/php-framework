<?php

declare(strict_types=1);

namespace Orbel\Database;

use Orbel\Config\Env;
use PDO;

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
        $database = $env->get('DB_DATABASE');
        $host = $env->get('DB_HOST', '127.0.0.1');
        $ca = $env->get('DB_SSL_CA');
        $mysql = 'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4';

        return match ($driver) {
            'sqlite' => new self('sqlite:' . $database, []),
            'mysql' => new self(
                sprintf($mysql, $host, $env->int('DB_PORT', 3306), $database),
                $ca === '' ? [] : self::mysqlTls($ca),
            ),
            'pgsql', 'postgres' => new self(
                sprintf('pgsql:host=%s;port=%d;dbname=%s', $host, $env->int('DB_PORT', 5432), $database)
                    . self::pgsqlTls($env->get('DB_SSL_MODE'), $ca),
                [],
            ),
            default => throw new DatabaseException(
                sprintf('Unknown DB_CONNECTION "%s": use sqlite, mysql or pgsql.', $driver),
            ),
        };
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
        // PHP 8.4 moved the MySQL constants to Pdo\Mysql and 8.5 deprecates the old ones.
        $prefix = PHP_VERSION_ID >= 80400 ? 'Pdo\Mysql::ATTR_' : 'PDO::MYSQL_ATTR_';
        // Without the pdo_mysql extension the constants are missing, and PDO refuses the connection anyway.
        $ssl = defined($prefix . 'SSL_CA') ? constant($prefix . 'SSL_CA') : null;
        $verify = defined($prefix . 'SSL_VERIFY_SERVER_CERT') ? constant($prefix . 'SSL_VERIFY_SERVER_CERT') : null;

        return is_int($ssl) && is_int($verify) ? [$ssl => $ca, $verify => true] : [];
    }
}
