<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Library;

use Orbel\Domain\ValueObject;

final readonly class SealedCode extends ValueObject
{
    public int $length;

    public function __construct(string $code)
    {
        $this->length = strlen($code);
    }
}
