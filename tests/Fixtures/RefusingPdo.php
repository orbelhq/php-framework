<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Override;
use PDO;
use PDOException;

/**
 * A database of SQLite that refuses its first statements, with one error.
 */
final class RefusingPdo extends PDO
{
    public private(set) int $asked = 0;

    public function __construct(private readonly int $error, private readonly int $refusals)
    {
        parent::__construct('sqlite::memory:');
    }

    #[Override]
    public function exec(string $statement): int|false
    {
        if (++$this->asked > $this->refusals) {
            return parent::exec($statement);
        }

        $refusal = new PDOException('refused');
        $refusal->errorInfo = ['HY000', $this->error, 'refused'];

        throw $refusal;
    }
}
