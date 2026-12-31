<?php

declare(strict_types=1);

namespace Orbel\Tests\Package\Keyring;

use LogicException;

/** What a project writes in `Keyrings.php`. */
final class Keyring
{
    private static ?self $open = null;

    /** @var list<string> */
    public private(set) array $doors = [];

    public static function openFor(string $door): void
    {
        $open = self::$open ?? throw new LogicException('Write this line in Keyrings.php.');
        $open->doors[] = $door;
    }

    /** @param callable(): mixed $file */
    public static function readIn(callable $file, string $name): self
    {
        $reading = new self();
        self::$open = $reading;
        $file();
        self::$open = null;

        return $reading->doors !== [] ? $reading : throw new LogicException("{$name} opens no door.");
    }
}
