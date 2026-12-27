<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Foundation;

use LogicException;
use Orbel\Database\DatabaseException;
use Orbel\Domain\NotFoundException;
use Orbel\Http\HttpException;
use Orbel\Routing\Route;
use Orbel\Testing\TestClient;
use Orbel\Testing\TestResponse;
use Orbel\Tests\Fixtures\Api;
use Orbel\Tests\Fixtures\CollectingLogger;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

final class DatabaseFailureTest extends TestCase
{
    #[TestWith(['23505', 7, ''])]
    #[TestWith(['23000', 1062, ''])]
    #[TestWith(['23000', 19, 'UNIQUE constraint failed: books.isbn'])]
    public function testAValueThatAnotherRowHasIsAConflict(string $state, int $code, string $message): void
    {
        self::answerTo(self::wrapped(self::error($state, $code, $message)))
            ->assertStatus(409)
            ->assertJsonPath('detail', 'Another row already has one of these values.');
    }

    #[TestWith(['23503', 7, ''])]
    #[TestWith(['23000', 1451, ''])]
    #[TestWith(['23000', 19, 'FOREIGN KEY constraint failed'])]
    public function testALinkToAnotherRowIsAConflict(string $state, int $code, string $message): void
    {
        self::answerTo(self::wrapped(self::error($state, $code, $message)))->assertStatus(409)->assertJsonPath(
            'detail',
            'Another row depends on this one, or the row that it names does not exist.',
        );
    }

    #[TestWith(['22001', 7])]
    #[TestWith(['22003', 1264])]
    public function testAValueTooLargeForItsColumnIsAConflict(string $state, int $code): void
    {
        self::answerTo(self::wrapped(self::error($state, $code)))->assertStatus(409)->assertJsonPath(
            'detail',
            'A value does not fit its column, such as a number or a text too large for it.',
        );
    }

    public function testAnErrorThatNoLibraryWrapsMeansTheSame(): void
    {
        self::answerTo(self::error('23505', 7))->assertStatus(409);
    }

    public function testABusyDatabaseIsFoundUnderTheErrorsOfALibraryThatTheLogKeeps(): void
    {
        $logger = new CollectingLogger();
        $error = self::wrapped(self::error('40P01', 7));

        self::answerTo($error, $logger)->assertStatus(503)->assertHeader('Retry-After', '1');

        $logged = $logger->contexts[0]['exception'] ?? null;
        self::assertInstanceOf(HttpException::class, $logged);
        self::assertSame($error, $logged->getPrevious());
    }

    public function testAFailedRollbackDoesNotHideTheDeadlockBeforeIt(): void
    {
        $rollback = new PDOException('SAVEPOINT does not exist', 0, self::wrapped(self::error('40001', 1213)));
        $rollback->errorInfo = ['42000', 1305, 'SAVEPOINT does not exist'];

        self::answerTo($rollback)->assertStatus(503)->assertHeader('Retry-After', '1');
    }

    public function testTheLogNamesTheConstraintThatTheClientDoesNotRead(): void
    {
        $logger = new CollectingLogger();
        $error = self::wrapped(self::error('23505', 7, 'books_isbn_key'));

        self::answerTo($error, $logger)->assertStatus(409);

        self::assertSame(['notice Request failed: {error}'], $logger->lines);
        self::assertSame($error, $logger->contexts[0]['exception'] ?? null);
    }

    public function testAnotherErrorOfTheDatabaseIsAFaultOfTheCode(): void
    {
        $logger = new CollectingLogger();
        $error = self::wrapped(self::error('42703', 7));

        self::answerTo($error, $logger)->assertStatus(500);

        self::assertSame($error, $logger->contexts[0]['exception'] ?? null);
    }

    #[DataProvider('meantErrors')]
    public function testAnErrorThatSaysWhatItMeansHidesTheOneOfTheDatabase(Throwable $error, int $status): void
    {
        self::answerTo($error)->assertStatus($status);
    }

    /**
     * @return iterable<string, array{Throwable, int}>
     */
    public static function meantErrors(): iterable
    {
        $cause = self::error('40P01', 7);

        yield 'an error of HTTP' => [new HttpException(502, 'No answer.', $cause), 502];

        yield 'one under another error' => [new LogicException('', 0, new HttpException(502, '', $cause)), 500];

        yield 'a fault of the code' => [new DatabaseException('A replica only reads.', previous: $cause), 500];

        yield 'a refusal under another error' => [new LogicException('', 0, new NotFoundException('', $cause)), 500];

        yield 'a refusal of the project' => [new NotFoundException('No book.', $cause), 404];
    }

    /**
     * As an ORM does: the error of its driver, then its own.
     */
    private static function wrapped(PDOException $error): RuntimeException
    {
        return new RuntimeException('The library failed.', 0, new RuntimeException('Its driver failed.', 0, $error));
    }

    private static function error(string $state, int $code, string $message = ''): PDOException
    {
        $error = new PDOException($message);
        $error->errorInfo = [$state, $code, $message];

        return $error;
    }

    private static function answerTo(Throwable $error, LoggerInterface $log = new CollectingLogger()): TestResponse
    {
        $app = Api::of([Route::get('/books', static fn(): never => throw $error)]);
        $app->services([LoggerInterface::class => $log]);

        return new TestClient($app)->get('/books');
    }
}
