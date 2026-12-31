<?php

declare(strict_types=1);

namespace Orbel\Routing\Features;

/** @internal */
final readonly class FeatureState
{
    private function __construct(private int $percent) {}

    public static function on(): self
    {
        return new self(100);
    }

    public static function off(): self
    {
        return new self(0);
    }

    /** `null` when nobody can write this state. */
    public static function read(string $state): ?self
    {
        return match (true) {
            $state === 'on' => self::on(),
            $state === 'off' => self::off(),
            preg_match('/\A[1-9]\d?%\z/', $state) === 1 => new self((int) $state),
            default => null,
        };
    }

    /** The slot of a caller never moves, so a larger share keeps the first ones (E16). */
    public function isOpenFor(string $feature, string $clientIp): bool
    {
        return crc32("{$feature} {$clientIp}") % 100 < $this->percent;
    }
}
