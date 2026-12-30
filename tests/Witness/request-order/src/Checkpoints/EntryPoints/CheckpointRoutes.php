<?php

declare(strict_types=1);

use Orbel\Routing\Route;
use RequestOrder\Checkpoints\Application\EnterWithBadge;
use RequestOrder\Checkpoints\Application\FirstGuard;
use RequestOrder\Checkpoints\Application\PassCheckpoint;
use RequestOrder\Checkpoints\Application\RefusingGuard;
use RequestOrder\Checkpoints\Application\SecondGuard;
use RequestOrder\Checkpoints\Application\SignIn;
use RequestOrder\Checkpoints\Application\SignInWithBadge;
use RequestOrder\Checkpoints\Application\SignInWithStaffBadge;
use RequestOrder\Checkpoints\EntryPoints\HeaderMiddleware;
use RequestOrder\Checkpoints\EntryPoints\InnerMiddleware;
use RequestOrder\Checkpoints\EntryPoints\LastMiddleware;
use RequestOrder\Checkpoints\EntryPoints\MiddlewareThatFailsAfter;
use RequestOrder\Checkpoints\EntryPoints\MiddlewareThatFailsBefore;
use RequestOrder\Checkpoints\EntryPoints\OuterMiddleware;
use RequestOrder\Checkpoints\EntryPoints\RepeatingMiddleware;
use RequestOrder\Checkpoints\EntryPoints\RouteMiddleware;
use RequestOrder\Checkpoints\EntryPoints\SlowMiddleware;
use RequestOrder\Checkpoints\EntryPoints\StoppingMiddleware;

Route::globalMiddleware(OuterMiddleware::class);
Route::globalMiddleware(InnerMiddleware::class);

Route::post('/v1/sessions', SignIn::class, 201)->public()->limitSignInAttempts('userId');
Route::post('/v1/badge-sessions', SignInWithBadge::class, 201)->public()->limitSignInAttempts('userId');
Route::post('/v1/door-openings', SignInWithStaffBadge::class, 201)->public()->limitSignInAttempts('userId');
Route::post('/v1/entries', EnterWithBadge::class, 204);
Route::post('/v1/checkpoints', PassCheckpoint::class, 204)
    ->guard(FirstGuard::class)
    ->guard(SecondGuard::class)
    ->middleware(RouteMiddleware::class)
    ->middleware(LastMiddleware::class);
Route::post('/v1/reordered-checkpoints', PassCheckpoint::class, 204)
    ->limit('1 per hour', per: 'ip')
    ->middleware(RouteMiddleware::class)
    ->guard(FirstGuard::class)
    ->middleware(LastMiddleware::class)
    ->guard(SecondGuard::class);
Route::post('/v1/private-checkpoints', PassCheckpoint::class, 204);
Route::post('/v1/refused-checkpoints', PassCheckpoint::class, 204)
    ->guard(RefusingGuard::class)
    ->guard(SecondGuard::class)
    ->limit('1 per hour', per: 'ip');
Route::post('/v1/limited-checkpoints', PassCheckpoint::class, 204)->limit('1 per hour', per: 'ip');
Route::post('/v1/checkpoints-that-fail-before', PassCheckpoint::class, 204)
    ->middleware(MiddlewareThatFailsBefore::class);
Route::post('/v1/checkpoints-that-fail-after', PassCheckpoint::class, 204)
    ->middleware(MiddlewareThatFailsAfter::class);
Route::post('/v1/repeated-checkpoints', PassCheckpoint::class, 204)->middleware(RepeatingMiddleware::class);
Route::post('/v1/checkpoints-that-never-continue', PassCheckpoint::class, 204)->middleware(StoppingMiddleware::class);
Route::post('/v1/slow-checkpoints', PassCheckpoint::class, 204)
    ->guard(FirstGuard::class)
    ->middleware(SlowMiddleware::class)
    ->limit('10 per hour', per: 'ip');
Route::post('/v1/checkpoints-with-headers', PassCheckpoint::class, 204)
    ->header('X-Door', 'door')
    ->middleware(HeaderMiddleware::class);
