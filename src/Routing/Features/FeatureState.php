<?php

declare(strict_types=1);

namespace Orbel\Routing\Features;

use Orbel\Application\Caller;
use Orbel\Security\Guard;

/** @internal */
final readonly class FeatureState
{
    private function __construct(private int $percent, private ?Guard $guard = null) {}

    public static function on(): self
    {
        return new self(100);
    }

    public static function off(): self
    {
        return new self(0);
    }

    /** `null` when nobody can write this state. */
    public static function read(string $state, FeatureGuards $guards): ?self
    {
        return match (true) {
            $state === 'on' => self::on(),
            $state === 'off' => self::off(),
            preg_match('/\A[1-9]\d?%\z/', $state) === 1 => new self((int) $state),
            default => self::forThoseOf($guards->named($state)),
        };
    }

    private static function forThoseOf(?Guard $guard): ?self
    {
        return $guard === null ? null : new self(100, $guard);
    }

    public function isOff(): bool
    {
        return $this->percent === 0;
    }

    public function isOpenFor(string $feature, Caller $caller): bool
    {
        return $this->guard?->allows($caller) ?? $this->isInShare($feature, $caller);
    }

    /** The slot of a caller never moves, so a larger share keeps the first ones (E16). */
    private function isInShare(string $feature, Caller $caller): bool
    {
        $person = $caller->id === '' ? $caller->address : $caller->id;

        return crc32("{$feature} {$person}") % 100 < $this->percent;
    }
}
