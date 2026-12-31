<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

use Orbel\Validation\Example;
use Orbel\Validation\Length;

final class BookRoomInput
{
    #[Example('REF-1')]
    #[Length(5, 5)]
    public string $code;
}
