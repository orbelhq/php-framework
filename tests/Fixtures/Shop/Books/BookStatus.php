<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures\Shop\Books;

enum BookStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
}
