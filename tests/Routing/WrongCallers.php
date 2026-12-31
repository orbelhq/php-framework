<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing;

use Closure;
use Desk\Badges\Application\SignInWithBadge;
use Orbel\Routing\Route;
use Orbel\Security\ApiKeys\ApiKeys;
use Orbel\Tests\Routing\Library\BookQueries;
use Orbel\Tests\Routing\Library\Mistakes;
use RequestOrder\Checkpoints\Application\FirstGuard;

/** Routes that are not clear about who can call them. */
final class WrongCallers
{
    /** @return iterable<string, array{string, Closure(): mixed}> */
    public static function visitors(): iterable
    {
        yield 'a recent sign in that nobody needs' => [
            'J30',
            static fn(): Route => self::listLoans()->public()->recentLogin(),
        ];
        yield 'a guard that a cache never asks' => [
            'B9',
            static fn(): Route => Route::file('/v1/covers', Mistakes::class, 'cover')
                ->public()->guard(FirstGuard::class),
        ];
    }

    /** @return iterable<string, array{string, Closure(): mixed}> */
    public static function programs(): iterable
    {
        yield 'a program where anybody can call' => [
            'J11',
            static fn(): Route => self::listLoans()->public()->accepts(ApiKeys::class),
        ];
        yield 'a sign in for a program' => [
            'J11',
            static fn(): Route => Route::post('/v1/badge-sessions', SignInWithBadge::class, 201)
                ->accepts(ApiKeys::class),
        ];
        yield 'a program that would have to sign in' => [
            'J11',
            static fn(): Route => self::listLoans()->accepts(ApiKeys::class)->recentLogin(),
        ];
    }

    private static function listLoans(): Route
    {
        return Route::get('/v1/loans', BookQueries::class, 'listLoans');
    }
}
