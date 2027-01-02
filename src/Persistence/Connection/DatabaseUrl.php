<?php

declare(strict_types=1);

namespace Orbel\Persistence\Connection;

use InvalidArgumentException;
use Orbel\Persistence\Engine\Engine;
use Orbel\Persistence\Engine\MySql;
use Orbel\Persistence\Engine\PostgreSql;
use Orbel\Persistence\Engine\Sqlite;

/** @internal */
final readonly class DatabaseUrl
{
    private const array SAME_MACHINE = ['127.0.0.1', 'localhost', '::1'];

    private const string FORMS = 'sqlite:data/app.db, '
        . 'mysql://user:password@host/name or postgresql://user:password@host/name';

    private function __construct(
        public string $host,
        public int $port,
        public string $name,
        public DatabaseCredentials $credentials,
        public bool $isPrivate,
    ) {}

    /**
     * @param string $setting the one that gave this address
     * @param list<string> $allowedPrivateHosts each `machine:port` that the project reaches without encryption
     */
    public static function engine(string $setting, string $url, array $allowedPrivateHosts): Engine
    {
        if (str_starts_with($url, 'sqlite:')) {
            return new Sqlite((string) preg_replace('#\Asqlite:(?://)?#', '', $url), $setting);
        }

        $scheme = (string) strstr($url, '://', before_needle: true);

        $address = match ($scheme) {
            'mysql' => self::read($url, 3_306, $allowedPrivateHosts),
            'postgresql' => self::read($url, 5_432, $allowedPrivateHosts),
            default => null,
        } ?? throw new InvalidArgumentException("{$setting} is written as " . self::FORMS . ' (P2).');

        return $scheme === 'mysql' ? new MySql($address) : new PostgreSql($address);
    }

    /** @return string this address, where the file of SQLite follows the folder of the project */
    public static function inProject(string $url, string $folder): string
    {
        return (string) preg_replace('#\Asqlite:(?://(?!/))?(?!/)#', "sqlite:{$folder}/", $url);
    }

    /** @param list<string> $allowedPrivateHosts */
    private static function read(string $url, int $usualPort, array $allowedPrivateHosts): ?self
    {
        $parts = parse_url($url);
        $host = trim($parts['host'] ?? '', '[]');
        $port = $parts['port'] ?? $usualPort;
        $name = rawurldecode(ltrim($parts['path'] ?? '', '/'));

        if ($host === '' || $name === '' || !isset($parts['user'])) {
            return null;
        }

        $credentials = new DatabaseCredentials(rawurldecode($parts['user']), rawurldecode($parts['pass'] ?? ''));

        $isPrivate = in_array($host, self::SAME_MACHINE, true)
            || in_array("{$host}:{$port}", $allowedPrivateHosts, true);

        return new self($host, $port, $name, $credentials, $isPrivate);
    }
}
