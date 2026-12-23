<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Http\Response;

/**
 * A response without an `id`.
 *
 * @extends Response<object>
 */
final class Greeting extends Response
{
    public string $text;

    public static function saying(string $text): self
    {
        return self::of((object) ['text' => $text]);
    }
}
