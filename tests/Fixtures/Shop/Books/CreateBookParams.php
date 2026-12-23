<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures\Shop\Books;

use Orbel\Validation\ListOf;
use Orbel\Validation\Lowercase;
use Orbel\Validation\Max;
use Orbel\Validation\Min;
use Orbel\Validation\Params;

class CreateBookParams extends Params
{
    #[Lowercase, Min(3), Max(20)]
    public string $isbn;

    #[Min(1), Max(80)]
    public string $title;

    #[Min(0)]
    public float $price;

    /** @var list<string> */
    #[ListOf('string'), Max(5)]
    public array $tags = [];
}
