<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability\Metrics;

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
            'step.route_ms' => 1.0,
            'step.caller_ms' => 1.0,
            'step.default_limit_ms' => 1.0,
            'step.middlewares_ms' => 2.0,
            'step.guards_ms' => 1.0,
            'step.input_ms' => 1.0,
            'step.route_limits_ms' => 1.0,
            'step.transaction_ms' => 1.0,
            'step.action_ms' => 1.0,
            'step.response_ms' => 1.0,
        ], self::library()->steps('POST /v1/books', '{"title":"Dune"}'));
    }

    #[TestDox('Stop after $last for $request')]
    #[TestWith(['POST /v1/books?title=Dune', 'input'])]
    #[TestWith(['GET /v1/nothing', 'route'])]
    #[TestWith(['GET /v1/secrets', 'default_limit'])]
    public function testStopAtARefusal(string $request, string $last): void
    {
        $steps = self::library()->steps($request, '{"title":"Dune"}');

        self::assertSame("step.{$last}_ms", array_key_last($steps));
    }

    public function testGoBackToTheTransactionWhenTheActionRefuses(): void
    {
        $site = new Site(static fn(): Route => Route::post('/v1/refused-books', RefuseBook::class, 204)->public());

        $steps = $site->steps('POST /v1/refused-books');

        self::assertSame(2.0, $steps['step.transaction_ms'] ?? 0.0);
        self::assertArrayNotHasKey('step.response_ms', $steps);
    }

    private static function library(): Site
    {
        return new Site(static fn(): mixed => require __DIR__ . '/../../Routing/Library/BookRoutes.php');
    }
}
