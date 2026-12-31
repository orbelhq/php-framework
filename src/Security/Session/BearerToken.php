<?php

declare(strict_types=1);

namespace Orbel\Security\Session;

/** @internal */
final readonly class BearerToken
{
    private const int BYTES = 32;

    public string $hash;

    private function __construct(public string $value)
    {
        $this->hash = hash('sha256', $value);
    }

    public static function random(): self
    {
        return new self(rtrim(strtr(base64_encode(random_bytes(self::BYTES)), '+/', '-_'), '='));
    }

    /** @param string $authorization the header, whose first word has no case (RFC 9110) */
    public static function in(string $authorization): ?self
    {
        return preg_match('/\ABearer +([\w-]{43})\z/i', $authorization, $found) === 1 ? new self($found[1]) : null;
    }
}
