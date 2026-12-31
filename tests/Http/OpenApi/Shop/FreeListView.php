<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\OpenApi\Shop;

use Orbel\Application\View;

final readonly class FreeListView extends View
{
    /** @param list<string> $labels */
    public function __construct(public array $labels) {}
}
