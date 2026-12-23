<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Http\Response;

/**
 * A response with an `id`, whose route may name its version.
 *
 * @extends Response<object>
 */
final class Draft extends Response
{
    public int $id;

    public string $text;

    public static function number(int $id, string $text = 'Hello'): self
    {
        return self::of((object) ['id' => $id, 'text' => $text]);
    }
}
