<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Library;

use Orbel\Action\Paging;

final class ListBooksInput
{
    public Paging $page;

    public bool $isNew = false;
}
