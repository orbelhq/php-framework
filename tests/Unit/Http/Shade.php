<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Http;

/**
 * A model whose properties are null, private or never set, for the reads of a resource.
 */
final class Shade
{
    public ?string $color = null;

    public int $size;

    private string $code = 'S-1';

    public function code(): string
    {
        return $this->code;
    }
}
