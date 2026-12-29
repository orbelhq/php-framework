<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Warehouse;

use Orbel\Application\View;

final readonly class CrateStateView extends View
{
    public function __construct(public CrateId $id, public CrateState $state) {}
}
