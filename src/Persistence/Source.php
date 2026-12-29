<?php

declare(strict_types=1);

namespace Orbel\Persistence;

/** @internal */
interface Source
{
    /** @return list<Row> */
    public function rows(Statement $statement): array;
}
