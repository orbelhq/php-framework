<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Warehouse;

use Orbel\Application\View;

final readonly class Unlisted extends View
{
    /** @param list<Box> $boxes */
    public function __construct(public string $id, public array $boxes) {}
}
