<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Http;

final readonly class Lamp
{
    /** A field the resource leaves out. */
    public string $secret;

    public function __construct(public int $id, public string $name)
    {
        $this->secret = 'hidden';
    }
}
