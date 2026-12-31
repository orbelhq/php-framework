<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence;

use Closure;
use Orbel\Persistence\Engine\OpenConnection;
use Orbel\Persistence\Engine\Result;
use Orbel\Persistence\Statement\Statement;
use Override;
use RuntimeException;

/** Something stops the program while this database works. */
final class BusyServer implements OpenConnection
{
    /** @var ?Closure(): void */
    public ?Closure $stop = null;

    #[Override]
    public function run(string $sql): void
    {
        ($this->stop ?? throw new RuntimeException('Interrupted.'))();
    }

    #[Override]
    public function query(Statement $statement): Result
    {
        throw new RuntimeException('Interrupted.');
    }

    #[Override]
    public function stopWaiting(): void {}
}
