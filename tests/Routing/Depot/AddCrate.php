<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Depot;

use Orbel\Application\Caller;
use Orbel\Persistence\Database;
use Orbel\Tests\Persistence\Crates;
use Orbel\Tests\Persistence\Warehouse\Box;
use Orbel\Tests\Persistence\Warehouse\BoxId;
use Orbel\Tests\Persistence\Warehouse\CrateView;
use Orbel\Tests\Persistence\Warehouse\Weight;
use RuntimeException;

final readonly class AddCrate
{
    public function __construct(private Database $database) {}

    public function run(Caller $caller, AddCrateInput $input): CrateView
    {
        $crate = Crates::new($input->label->text, $caller->now);

        if ($input->kilograms !== null) {
            $crate->pack([new Box(BoxId::new(), new Weight($input->kilograms))]);
        }

        $this->database->save('crates', $crate, searchable: ['label']);

        return $input->fails ? throw new RuntimeException('It fails after it saved.') : CrateView::of($crate);
    }
}
