<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Library;

final class BookInput
{
    public string $title;

    public ?Shelf $shelf = null;
}
