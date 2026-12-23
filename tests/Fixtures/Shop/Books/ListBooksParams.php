<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures\Shop\Books;

use Orbel\Validation\OneOf;
use Orbel\Validation\Params;

final class ListBooksParams extends Params
{
    public ?BookStatus $status = null;

    #[OneOf('id', '-id', 'title', '-title')]
    public string $sort = 'id';
}
