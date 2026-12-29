<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Depot;

use Orbel\Application\Caller;
use Orbel\Persistence\Database;
use Orbel\Tests\Persistence\Warehouse\Crate;
use Orbel\Tests\Persistence\Warehouse\CrateId;
use Orbel\Tests\Persistence\Warehouse\CrateView;

final readonly class RelabelCrate
{
    public function __construct(private Database $database) {}

    public function run(Caller $caller, CrateId $crateId, AddCrateInput $input): CrateView
    {
        $crate = $this->database->get(Crate::class, 'FROM crates WHERE id = ?', $crateId);
        $crate->rename($input->label);
        $this->database->save('crates', $crate, searchable: ['label']);

        return CrateView::of($crate);
    }
}
