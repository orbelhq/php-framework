<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Orbel\Data\Model;

/**
 * A model with a field of no type, a static property that is no field, and a constructor that the hydrator skips.
 */
#[Model]
final class Sticker
{
    public static int $printed = 0;

    public string $label;

    /** @var string|null */
    public $shape;

    public function __construct()
    {
        ++self::$printed;
    }
}
