<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Depot;

use Orbel\Application\Caller;
use Orbel\Persistence\Database;
use Orbel\Tests\Persistence\Warehouse\Crate;
use Orbel\Tests\Persistence\Warehouse\CrateId;

final readonly class RemoveCrate
{
    public function __construct(private Database $database) {}

    public function run(Caller $caller, CrateId $crateId): void
    {
        $this->database->remove('crates', $this->database->get(Crate::class, 'FROM crates WHERE id = ?', $crateId));
    }
}
