<?php

declare(strict_types=1);

namespace Orbel\Security\Limits;

/** @internal */
final readonly class SignInLimits
{
    private const string PERIOD = '15 minutes';

    private const int PER_USER = 10;

    public function __construct(private int $perIp) {}

    /**
     * The one of a user comes first: what it refuses does not use up the address of a whole school (J5).
     *
     * @return list<Limit>
     */
    public function of(string $field): array
    {
        return [
            Limit::read(self::PER_USER . ' per ' . self::PERIOD, [$field, Limit::IP]),
            Limit::read("{$this->perIp} per " . self::PERIOD, [Limit::IP]),
        ];
    }
}
