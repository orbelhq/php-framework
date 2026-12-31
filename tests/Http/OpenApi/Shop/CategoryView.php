<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\OpenApi\Shop;

use Orbel\Application\View;

final readonly class CategoryView extends View
{
    public function __construct(public Category $category) {}
}
