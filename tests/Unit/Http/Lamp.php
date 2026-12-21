<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Http;

use Orbel\Data\Model;

#[Model]
final readonly class Lamp
{
    public int $id;

    public string $name;

    /** A field the resource leaves out. */
    public string $secret;
}
