<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Validation\ListOf;
use Orbel\Validation\Max;
use Orbel\Validation\Params;

final class ListsParams extends Params
{
    /** @var list<int>|null */
    #[ListOf('int'), Max(2)]
    public ?array $ids = null;

    public ?int $count = null;
}
