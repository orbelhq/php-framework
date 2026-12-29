<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Depot;

use Orbel\Application\Caller;
use Orbel\Persistence\Database;
use Orbel\Tests\Persistence\Crates;

final readonly class SaveAnywhere
{
    public function __construct(private Database $database) {}

    public function run(Caller $caller): void
    {
        $this->database->save('crates', Crates::new('Anywhere', $caller->now), searchable: ['label']);
    }
}
