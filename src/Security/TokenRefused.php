<?php

declare(strict_types=1);

namespace Orbel\Security;

use RuntimeException;
use Throwable;

/**
 * Only the logs say the reason: the caller reads that nobody is signed in (J67).
 *
 * @internal
 */
final class TokenRefused extends RuntimeException
{
    public const string INVALID = 'invalid_token';

    /** @param string $reason such as `token_expired`, and never a part of the token */
    public function __construct(public readonly string $reason, ?Throwable $previous = null)
    {
        parent::__construct("This token is refused: {$reason}.", previous: $previous);
    }
}
