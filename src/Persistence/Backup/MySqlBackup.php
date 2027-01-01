<?php

declare(strict_types=1);

namespace Orbel\Persistence\Backup;

use Closure;
use Orbel\Persistence\Connection\DatabaseUrl;
use Orbel\Persistence\Engine\MySql;
use Orbel\Persistence\Engine\MySqlEncryption;
use Override;
use RuntimeException;

/** @internal */
final readonly class MySqlBackup implements Backup
{
    private const string COUNT_TABLES
        = 'SELECT count(*) FROM information_schema.tables WHERE table_schema = DATABASE()';

    private const string SOURCE = 'the client tools of MySQL 8.4, from https://dev.mysql.com/downloads/';

    public function __construct(private MySql $server, private DatabaseUrl $address) {}

    #[Override]
    public function extension(): string
    {
        return 'sql';
    }

    #[Override]
    public function save(string $copy): void
    {
        $this->withLogin(fn(string $login) => self::tool('mysqldump')->run([
            $login,
            '--single-transaction',
            '--routines',
            '--events',
            '--no-tablespaces',
            '--set-gtid-purged=OFF',
            "--result-file={$copy}",
            $this->address->name,
        ]));

        Definers::remove($copy);
        Checksum::append($copy);
    }

    #[Override]
    public function check(string $copy): void
    {
        Checksum::check($copy);
    }

    #[Override]
    public function restore(string $copy): void
    {
        RestoreTarget::refuseTables($this->server->open(), self::COUNT_TABLES, $this->address->name);

        try {
            $mysql = self::tool('mysql')->withoutLimit();
            $this->withLogin(fn(string $login) => $mysql->run([$login, $this->address->name], $copy));
        } catch (RuntimeException $refusal) {
            // MySQL cannot undo the tables that it has already made.
            throw new RuntimeException(
                "{$refusal->getMessage()} A part of the copy is there: empty {$this->address->name} first (G6).",
                previous: $refusal,
            );
        }
    }

    /**
     * MySQL says that a password in the environment is not safe, so it is in a file that only this account reads.
     *
     * @param Closure(string): void $work receives the option that names this file
     */
    private function withLogin(Closure $work): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'orbel');

        try {
            file_put_contents($file, $this->login());
            $work("--defaults-file={$file}");
        } finally {
            unlink($file);
        }
    }

    private function login(): string
    {
        $options = [
            'host' => $this->address->host,
            'port' => (string) $this->address->port,
            'user' => $this->address->credentials->user,
            'password' => $this->address->credentials->password,
            ...$this->encryption(),
        ];
        $line = static fn(string $name, string $value): string => "{$name}=\"" . addcslashes($value, '\\"') . "\"\n";

        return "[client]\n" . implode('', array_map($line, array_keys($options), $options));
    }

    /** @return array<string, string> */
    private function encryption(): array
    {
        return $this->address->isPrivate
            ? ['ssl-mode' => 'PREFERRED']
            : ['ssl-mode' => 'VERIFY_IDENTITY', 'ssl-ca' => MySqlEncryption::authorities()];
    }

    private static function tool(string $name): Process
    {
        return new Process($name, self::SOURCE);
    }
}
