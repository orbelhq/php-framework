<?php

declare(strict_types=1);

namespace Orbel\Persistence\Backup;

use Orbel\Persistence\Connection\DatabaseUrl;
use Orbel\Persistence\Engine\PostgreSql;
use Override;
use RuntimeException;

/** @internal */
final readonly class PostgreSqlBackup implements Backup
{
    private const string SOURCE = 'the client tools of PostgreSQL, in the version of your server, '
        . 'such as the package postgresql-client';

    private const string COUNT_TABLES = 'SELECT count(*) FROM information_schema.tables '
        . 'WHERE table_schema = current_schema()';

    public function __construct(private PostgreSql $server, private DatabaseUrl $address) {}

    #[Override]
    public function extension(): string
    {
        return 'dump';
    }

    #[Override]
    public function save(string $copy): void
    {
        $this->tool('pg_dump')->run(['--no-password', '--format=custom', '--no-owner', "--file={$copy}"]);
        Checksum::append($copy);
    }

    #[Override]
    public function check(string $copy): void
    {
        Checksum::check($copy);

        try {
            $this->tool('pg_restore')->run(['--file=/dev/null', $copy]);
        } catch (RuntimeException $refusal) {
            throw new RuntimeException("{$copy} cannot be used. {$refusal->getMessage()} (G6)", previous: $refusal);
        }
    }

    #[Override]
    public function restore(string $copy): void
    {
        RestoreTarget::refuseTables($this->server->open(), self::COUNT_TABLES, $this->address->name);
        $wholeOrNothing = ['--single-transaction', '--exit-on-error'];
        $database = "--dbname={$this->address->name}";
        $this->tool('pg_restore')->withoutLimit()
            ->run(['--no-password', '--no-owner', ...$wholeOrNothing, $database, $copy]);
    }

    private function tool(string $name): Process
    {
        $encryption = $this->address->isPrivate
            ? ['PGSSLMODE' => 'prefer']
            : ['PGSSLMODE' => 'verify-full', 'PGSSLROOTCERT' => 'system'];

        return new Process($name, self::SOURCE, [
            'PGHOST' => $this->address->host,
            'PGPORT' => (string) $this->address->port,
            'PGDATABASE' => $this->address->name,
            'PGUSER' => $this->address->credentials->user,
            'PGPASSWORD' => $this->address->credentials->password,
            ...$encryption,
        ]);
    }
}
