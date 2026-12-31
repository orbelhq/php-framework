<?php

declare(strict_types=1);

namespace Orbel\Persistence\Engine;

use Orbel\Persistence\Statement\Statement;

/**
 * What a driver of PHP gives, with the same words and the same error for each database.
 *
 * @internal
 */
interface OpenConnection
{
    /** Several statements can follow each other. */
    public function run(string $sql): void;

    public function query(Statement $statement): Result;

    /** After this, PHP closes it without waiting for an answer. */
    public function stopWaiting(): void;
}
