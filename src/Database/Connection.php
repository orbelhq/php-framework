<?php

declare(strict_types=1);

namespace Orbel\Database;

use Closure;
use PDO;
use PDOException;

/**
 * The connection of a `Database`, opened by its first statement. A worker serves requests for days with the same one,
 * which the server may close meanwhile: after `recheck()`, the next statement first asks whether the connection still
 * answers, and opens another one if not. No statement ever runs twice.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Connection
{
    private ?PDO $pdo = null;

    private bool $mustBeChecked = false;

    /**
     * @param Closure(): PDO $connect
     */
    public function __construct(private readonly Closure $connect) {}

    public function recheck(): void
    {
        $this->mustBeChecked = true;
    }

    public function pdo(): PDO
    {
        if ($this->mustBeChecked) {
            $this->forgetIfLost();
        }

        return $this->pdo ??= $this->open();
    }

    private function forgetIfLost(): void
    {
        $this->mustBeChecked = false;

        try {
            $this->pdo?->query('SELECT 1');
        } catch (PDOException) {
            $this->pdo = null;
        }
    }

    private function open(): PDO
    {
        $pdo = ($this->connect)();
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        return $pdo;
    }
}
