<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Orbel\Data\Repository;

/**
 * @extends Repository<Category>
 */
final class CategoryRepository extends Repository
{
    protected string $model = Category::class;
}
