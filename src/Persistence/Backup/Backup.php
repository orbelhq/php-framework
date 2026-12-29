<?php

declare(strict_types=1);

namespace Orbel\Persistence\Backup;

use RuntimeException;

/** @internal */
interface Backup
{
    /** @return string the end of the name of a copy, such as `db` */
    public function extension(): string;

    /** Copies the database, even while it works. */
    public function save(string $copy): void;

    /** @throws RuntimeException when the copy is damaged */
    public function check(string $copy): void;

    /** @throws RuntimeException when there is already a database */
    public function restore(string $copy): void;
}
