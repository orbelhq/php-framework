<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Depot;

use Orbel\Decimal\Decimal;
use Orbel\Tests\Persistence\Warehouse\Label;

final readonly class AddCrateInput
{
    public function __construct(public Label $label, public bool $fails = false, public ?Decimal $kilograms = null) {}
}
