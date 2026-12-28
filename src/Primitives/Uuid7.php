<?php

declare(strict_types=1);

namespace Orbel\Kernel\Primitives;

/**
 * The only place of this folder that reads the time and chance. The form comes from RFC 9562, section 5.7.
 *
 * @internal
 */
final readonly class Uuid7
{
    public static function next(): string
    {
        $time = sprintf('%012x', (int) (microtime(true) * 1_000));
        $chance = bin2hex(random_bytes(9));
        $variant = dechex(random_int(0b1000, 0b1011));

        return sprintf(
            '%s-%s-7%s-%s%s-%s',
            substr($time, 0, 8),
            substr($time, 8),
            substr($chance, 0, 3),
            $variant,
            substr($chance, 3, 3),
            substr($chance, 6),
        );
    }
}
