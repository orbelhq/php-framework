<?php

declare(strict_types=1);

namespace Orbel\Testing;

use Orbel\Persistence\Connection\DatabaseUrl;
use Orbel\Persistence\Engine\OpenConnection;

/**
 * The database of one test, that goes away with it.
 *
 * @internal
 */
final readonly class EmptyDatabase
{
    public string $address;

    private bool $isAFile;

    private string $name;

    private TemporaryFiles $files;

    /**
     * @param string $server the address of a database, that stays as it is: the new one is beside it
     * @param list<string> $allowedPrivateHosts
     */
    public function __construct(private string $server, private array $allowedPrivateHosts)
    {
        $this->files = new TemporaryFiles();
        $this->name = basename($this->files->prefix);
        $this->isAFile = $server === '' || str_starts_with($server, 'sqlite:');

        if ($this->isAFile) {
            $this->address = "sqlite:{$this->files->prefix}.db";
            touch("{$this->files->prefix}.db");
        } else {
            $this->address = dirname($server) . "/{$this->name}";
            $this->open()->run("CREATE DATABASE {$this->name}");
        }
    }

    public function __destruct()
    {
        if (!$this->isAFile) {
            $evenWhenItIsUsed = str_starts_with($this->server, 'postgresql:') ? ' WITH (FORCE)' : '';
            $this->open()->run("DROP DATABASE {$this->name}{$evenWhenItIsUsed}");
        }
    }

    private function open(): OpenConnection
    {
        $connection = DatabaseUrl::engine('DATABASE_URL', $this->server, $this->allowedPrivateHosts)->open();

        // A connection of the core to MySQL only reads, until it says that it writes.
        if (str_starts_with($this->server, 'mysql:')) {
            $connection->run('SET SESSION TRANSACTION READ WRITE');
        }

        return $connection;
    }
}
