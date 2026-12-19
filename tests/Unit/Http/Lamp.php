<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Http;

final readonly class Lamp
{
    public function __construct(public int $id, public string $name, public string $secret = 'hidden') {}
}
