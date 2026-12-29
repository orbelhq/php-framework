<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Library;

use Orbel\Action\Paging;

final class ListBooksInput
{
    public Paging $page;

    public bool $isNew = false;
}
