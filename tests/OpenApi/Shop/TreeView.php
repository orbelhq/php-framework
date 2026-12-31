<?php

declare(strict_types=1);

namespace Orbel\Tests\OpenApi\Shop;

use Orbel\Application\View;

final readonly class TreeView extends View
{
    public function __construct(public Tree $tree) {}
}
