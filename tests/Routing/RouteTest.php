<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing;

use LogicException;
use Orbel\Routing\Route;
use Orbel\Tests\Http\Server\Site;
use Orbel\Tests\Routing\Library\AddBook;
use Orbel\Tests\Routing\Library\PriceBook;
use Orbel\Tests\Routing\Library\SignInWithCard;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class RouteTest extends TestCase
{
    #[TestWith(['colour'], 'an unknown field')]
    #[TestWith(['price'], 'a value of two fields')]
    public function testRefusesToCountWhatIsNotOneValue(string $name): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            "no value is sent as {$name}, so the core cannot count it. Use ip, caller, shelf (H20).",
        );

        new Site(static fn(): Route => Route::post('/v1/books', PriceBook::class)->public()->limit('1 per day', $name));
    }

    public function testRefusesToCountTheSignInsOfAFieldThatNobodySends(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('no value is sent as car,');

        new Site(static fn(): Route => Route::post('/v1/sessions', SignInWithCard::class, 201)
            ->public()
            ->limitSignInAttempts('car'));
    }

    public function testRefusesToCountTheSignInsOfAnotherAction(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('is for an action that returns NewSession');

        new Site(static fn(): Route => Route::post('/v1/books', AddBook::class, 201)
            ->public()
            ->limitSignInAttempts('title'));
    }
}
