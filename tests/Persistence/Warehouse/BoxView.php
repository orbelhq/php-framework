<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Warehouse;

use Orbel\Application\View;

final readonly class BoxView extends View
{
    public function __construct(public BoxId $id, public Weight $weight) {}
}
