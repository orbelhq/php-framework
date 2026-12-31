<?php

declare(strict_types=1);

namespace Orbel\Persistence;

use Orbel\Persistence\Statement\Statement;

/** @internal */
interface Source
{
    /** @return list<Row> */
    public function rows(Statement $statement): array;
}
