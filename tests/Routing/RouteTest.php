<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing;

use LogicException;
use Orbel\Routing\Route;
use Orbel\Tests\Http\Server\Site;
use Orbel\Tests\Routing\Library\PriceBook;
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
            "no value is sent as {$name}, so ->limit() cannot count it. Use ip, caller, shelf (H20).",
        );

        new Site(static fn(): Route => Route::post('/v1/books', PriceBook::class)->public()->limit('1 per day', $name));
    }
}
