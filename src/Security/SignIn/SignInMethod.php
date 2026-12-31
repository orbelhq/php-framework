<?php

declare(strict_types=1);

namespace Orbel\Security\SignIn;

use Orbel\Domain\ShortName;
use Orbel\Domain\SnakeCase;

/**
 * How somebody signed in: `password` for `SignIn`, and `employee_card` for `SignInWithEmployeeCard`.
 *
 * @internal
 */
final class SignInMethod
{
    public const string PASSWORD = 'password';

    private const string PIN = 'pin';

    /** The length of its column. */
    private const int MAX_LENGTH = 30;

    public const string NAMES = 'SignIn, or SignInWith… and at most 30 characters, such as SignInWithBadge';

    /** @return string empty for an action that opens no session */
    public static function of(string $action): string
    {
        $name = ShortName::of($action);

        if ($name === 'SignIn') {
            return self::PASSWORD;
        }

        preg_match('/\ASignInWith([A-Z][A-Za-z0-9]*)\z/', $name, $found);
        $method = SnakeCase::of($found[1] ?? '');

        return strlen($method) <= self::MAX_LENGTH ? $method : '';
    }

    /** A few digits alone do not open what changes the access to an account (J30). */
    public static function isWeak(string $method): bool
    {
        return $method === self::PIN;
    }

    /** @param string $method the one of the first proof */
    public static function withSecondProof(string $method): string
    {
        return "{$method}+mfa";
    }
}
