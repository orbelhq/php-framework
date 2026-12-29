<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Library;

use Orbel\Application\PageRequest;

final class ListBooksInput
{
    public PageRequest $page;

    public bool $isNew = false;
}
