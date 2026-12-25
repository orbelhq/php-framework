<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Foundation;

use Orbel\Http\HttpException;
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
    #[TestWith(['25006', 7])]
    #[TestWith(['HY000', 1836])]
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

    #[TestWith(['57014', 7])]
    #[TestWith(['HY000', 3024])]
    public function testAStatementThatWasStoppedIsNotSentAgainAtOnce(string $state, int $code): void
    {
        $answer = self::answerOf($state, $code)->assertStatus(503);

        self::assertSame('The data took too long to answer.', $answer->json()['detail'] ?? null);
        self::assertFalse($answer->response->hasHeader('Retry-After'));
    }

    #[TestWith(['42703', 7])]
    #[TestWith(['HY000', 1])]
    public function testAnErrorOfTheCodeIsNoOutage(string $state, int $code): void
    {
        self::answerOf($state, $code)->assertStatus(500);
    }

    /**
     * Docker forgets the name of a container that stops: the database is down, and `DATABASE_URL` is right.
     */
    #[TestWith(['08006', 7, 'could not translate host name "db" to address'])]
    #[TestWith(['HY000', 2002, 'php_network_getaddresses: getaddrinfo for db failed'])]
    public function testAHostThatHasNoAddressIsADatabaseThatIsDown(string $state, int $code, string $message): void
    {
        $answer = self::answerTo(self::error($state, $code, $message), new CollectingLogger())->assertStatus(503);

        self::assertSame('1', $answer->response->getHeaderLine('Retry-After'));
    }

    #[TestWith(['08006', 7, 'port 5432 failed: FATAL:  password authentication failed for user "app"'])]
    #[TestWith(['08006', 7, 'port 5432 failed: FATAL:  database "shop" does not exist'])]
    #[TestWith(['HY000', 1045, 'Access denied for user'])]
    #[TestWith(['HY000', 1049, 'Unknown database'])]
    #[TestWith(['HY000', 14, 'unable to open database file'])]
    public function testAWrongDatabaseUrlIsNotABusyDatabase(string $state, int $code, string $message): void
    {
        $logger = new CollectingLogger();
        $answer = self::answerTo(self::error($state, $code, $message), $logger)->assertStatus(503);
        $error = $logger->contexts[0]['exception'] ?? null;

        self::assertFalse($answer->response->hasHeader('Retry-After'));
        self::assertSame('The API has no access to its data.', $answer->json()['detail'] ?? null);
        self::assertInstanceOf(HttpException::class, $error);
        self::assertSame(
            'The database refuses the connection, it is not busy: check DATABASE_URL and DATABASE_READ_URL.',
            $error->getPrevious()?->getMessage(),
        );
    }

    #[TestWith(['FATAL:  sorry, too many clients already'])]
    #[TestWith(['FATAL:  the database system is starting up'])]
    #[TestWith(['port 5432 failed: Connection refused'])]
    #[TestWith(['port 5432 failed: timeout expired'])]
    public function testAServerThatIsFullOrDownIsAskedAgain(string $message): void
    {
        self::answerTo(self::error('08006', 7, $message))->assertHeader('Retry-After', '1');
    }

    public function testAnOutageIsLogged(): void
    {
        $logger = new CollectingLogger();

        self::answerTo(self::error('08006', 7), $logger);

        self::assertSame(['error Request failed: {error}'], $logger->lines);
    }

    private static function answerOf(string $state, int $code): TestResponse
    {
        return self::answerTo(self::error($state, $code));
    }

    private static function error(string $state, int $code, string $message = 'The server says why.'): PDOException
    {
        $error = new PDOException($message);
        $error->errorInfo = [$state, $code, $message];

        return $error;
    }

    private static function answerTo(PDOException $error, LoggerInterface $log = new CollectingLogger()): TestResponse
    {
        $app = Api::of([Route::get('/books', static fn(): never => throw $error)]);
        $app->container->instance(LoggerInterface::class, $log);

        return new TestClient($app)->get('/books');
    }
}
