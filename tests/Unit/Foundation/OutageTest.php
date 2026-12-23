<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Foundation;

use Orbel\Routing\Route;
use Orbel\Testing\TestClient;
use Orbel\Testing\TestResponse;
use Orbel\Tests\Fixtures\Api;
use Orbel\Tests\Fixtures\CollectingLogger;
use PDOException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class OutageTest extends TestCase
{
    #[TestWith(['08006', 7])]
    #[TestWith(['40P01', 7])]
    #[TestWith(['HY000', 2002])]
    #[TestWith(['HY000', 1205])]
    #[TestWith(['HY000', 5])]
    public function testADatabaseThatIsDownOrBusyIsAskedAgain(string $state, int $code): void
    {
        self::answerOf($state, $code)
            ->assertStatus(503)
            ->assertHeader('Retry-After', '1')
            ->assertJsonPath('detail', 'The API is busy. Try again in a moment.');
    }

    #[TestWith(['57P01', 7])]
    #[TestWith(['HY000', 7])]
    #[TestWith(['HY000', 2006])]
    public function testALostConnectionDoesNotSayToSendTheChangeAgain(string $state, int $code): void
    {
        $answer = self::answerOf($state, $code)->assertStatus(503);

        self::assertFalse($answer->response->hasHeader('Retry-After'));
    }

    #[TestWith(['42703', 7])]
    #[TestWith(['HY000', 1])]
    public function testAnErrorOfTheCodeIsNoOutage(string $state, int $code): void
    {
        self::answerOf($state, $code)->assertStatus(500);
    }

    public function testAnOutageIsLogged(): void
    {
        $logger = new CollectingLogger();

        self::answerOf('08006', 7, $logger);

        self::assertSame(['error Request failed: {error}'], $logger->lines);
    }

    private static function answerOf(string $state, int $code, ?LoggerInterface $logger = null): TestResponse
    {
        $error = new PDOException('The server says why.');
        $error->errorInfo = [$state, $code, 'The server says why.'];
        $app = Api::of([Route::get('/books', static fn(): never => throw $error)]);
        $app->container->instance(LoggerInterface::class, $logger ?? new CollectingLogger());

        return new TestClient($app)->get('/books');
    }
}
