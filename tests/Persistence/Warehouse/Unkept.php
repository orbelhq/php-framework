<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Warehouse;

use Orbel\Application\View;

final readonly class Unkept extends View
{
    public string $label;

    public function __construct(string $name)
    {
        $this->label = $name;
    }
}
