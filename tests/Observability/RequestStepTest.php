<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability;

use Orbel\Routing\Route;
use Orbel\Tests\Http\Server\Site;
use Orbel\Tests\Routing\Library\RefuseBook;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class RequestStepTest extends TestCase
{
    public function testFollowEachOtherAndComeBackToTheMiddlewares(): void
    {
        self::assertSame([
            'orbel.step.route_ms' => 1.0,
            'orbel.step.caller_ms' => 1.0,
            'orbel.step.default_limit_ms' => 1.0,
            'orbel.step.middlewares_ms' => 2.0,
            'orbel.step.guards_ms' => 1.0,
            'orbel.step.input_ms' => 1.0,
            'orbel.step.route_limits_ms' => 1.0,
            'orbel.step.transaction_ms' => 1.0,
            'orbel.step.action_ms' => 1.0,
            'orbel.step.response_ms' => 1.0,
        ], self::library()->steps('POST /v1/books', '{"title":"Dune"}'));
    }

    #[TestDox('Stop after $last for $request')]
    #[TestWith(['POST /v1/books?title=Dune', 'input'])]
    #[TestWith(['GET /v1/nothing', 'route'])]
    #[TestWith(['GET /v1/secrets', 'default_limit'])]
    public function testStopAtARefusal(string $request, string $last): void
    {
        $steps = self::library()->steps($request, '{"title":"Dune"}');

        self::assertSame("orbel.step.{$last}_ms", array_key_last($steps));
    }

    public function testGoBackToTheTransactionWhenTheActionRefuses(): void
    {
        $site = new Site(static fn(): Route => Route::post('/v1/refused-books', RefuseBook::class, 204)->public());

        $steps = $site->steps('POST /v1/refused-books');

        self::assertSame(2.0, $steps['orbel.step.transaction_ms'] ?? 0.0);
        self::assertArrayNotHasKey('orbel.step.response_ms', $steps);
    }

    private static function library(): Site
    {
        return new Site(static fn(): mixed => require __DIR__ . '/../Routing/Library/BookRoutes.php');
    }
}
