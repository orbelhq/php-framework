<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability\Logging;

use Closure;
use DateException;
use DateTimeImmutable;
use LogicException;
use Orbel\Observability\Logging\ExceptionFields;
use Orbel\Observability\Logging\Level;
use Orbel\Tests\Observability\Floor;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;
use UnhandledMatchError;
use ValueError;

final class ExceptionFieldsTest extends TestCase
{
    public function testSaysTheTypeOfTheException(): void
    {
        self::assertSame(LogicException::class, ExceptionFields::of(new LogicException('Broken'))['exception.type']);
    }

    public function testSaysTheWholeChainOfCauses(): void
    {
        $error = new RuntimeException('No receipt', 0, new LogicException('No printer'));

        self::assertSame('No receipt < LogicException: No printer', self::message($error));
    }

    public function testALongMessageDoesNotCutTheFirstCause(): void
    {
        $error = new RuntimeException(str_repeat('x', 2_000), 0, new LogicException('No printer'));

        self::assertStringEndsWith(' < LogicException: No printer', self::message($error));
    }

    public function testCountsTheQuotesOfAMessageAsTheyAreWritten(): void
    {
        $error = new RuntimeException(str_repeat('"', 2_000), 0, new LogicException('No printer'));
        $message = self::message($error);

        self::assertStringEndsWith(' < LogicException: No printer', $message);
        self::assertLessThanOrEqual(1_026, strlen(json_encode($message, JSON_THROW_ON_ERROR)));
    }

    public function testGivesTheRoomOfTheShortMessagesToTheLongOne(): void
    {
        $error = new LogicException(str_repeat('x', 2_000));

        for ($causes = 1; $causes < 8; $causes++) {
            $error = new LogicException('Not saved', 0, $error);
        }

        self::assertSame(1_024, strlen(self::message($error)));
    }

    public function testCutsNoMessageWhenTheChainFits(): void
    {
        $long = str_repeat('x', 700);
        $error = new RuntimeException($long, 0, new LogicException('No printer'));

        self::assertSame("{$long} < LogicException: No printer", self::message($error));
    }

    public function testKeepsTheFirstCauseOfAVeryLongChain(): void
    {
        $error = new LogicException('No printer');

        for ($causes = 1; $causes < 300; $causes++) {
            $error = new LogicException("Refused {$causes}", 0, $error);
        }

        self::assertStringStartsWith('Refused 299 < ', self::message($error));
        self::assertStringEndsWith(' < LogicException: No printer', self::message($error));
        self::assertTrue(ExceptionFields::of($error)['truncated']);
    }

    public function testSaysThatAMessageIsCut(): void
    {
        self::assertTrue(ExceptionFields::of(new LogicException(str_repeat('x', 2_000)))['truncated']);
        self::assertFalse(ExceptionFields::of(new LogicException('Broken'))['truncated']);
    }

    public function testSaysWhereEachCauseIs(): void
    {
        $cause = new LogicException('No printer');
        $calls = ExceptionFields::of(new RuntimeException('No receipt', 0, $cause))['exception.stacktrace'];

        self::assertStringContainsString("LogicException {$cause->getFile()}:{$cause->getLine()}\n", $calls);
    }

    public function testNeverSaysWhatAFunctionReceived(): void
    {
        $calls = ExceptionFields::of(self::failWith('s3cr3t'))['exception.stacktrace'];

        self::assertStringContainsString('failWith', $calls);
        self::assertStringNotContainsString('s3cr3t', $calls);
    }

    public function testNeverQuotesTheRowOfADatabaseError(): void
    {
        $error = new RuntimeException('Not saved', 0, new PDOException('Duplicate entry ada@example.com', 23000));

        self::assertSame('Not saved < PDOException: SQL error 23000', self::message($error));
    }

    public function testNeverQuotesARowThatAnotherMessageRepeats(): void
    {
        $cause = new PDOException('Duplicate entry ada@example.com', 23000);
        $error = new RuntimeException("Not saved: {$cause->getMessage()}", 0, $cause);

        self::assertSame('Not saved: SQL error 23000 < PDOException: SQL error 23000', self::message($error));
    }

    public function testNeverQuotesARowThatAnotherMessageRepeatsInPart(): void
    {
        $cause = new PDOException('SQLSTATE[23000]: Duplicate entry ada@example.com', 23000);
        $cause->errorInfo = ['23000', 1062, 'Duplicate entry ada@example.com'];
        $error = new RuntimeException('Not saved: Duplicate entry ada@example.com', 0, $cause);

        self::assertSame('Not saved: SQL error 23000 < PDOException: SQL error 23000', self::message($error));
    }

    public function testNeverQuotesARowWhenTheDatabaseErrorIsFarInTheChain(): void
    {
        $error = new LogicException('No printer');

        for ($causes = 1; $causes < 9; $causes++) {
            $error = new LogicException("Refused {$causes}", 0, $error);
        }

        $cause = new PDOException('Duplicate entry ada@example.com', 23000, $error);
        $error = new RuntimeException("Not saved: {$cause->getMessage()}", 0, $cause);

        self::assertStringStartsWith('Not saved: SQL error 23000 < ', self::message($error));
    }

    public function testAcceptsACauseWithoutAMessage(): void
    {
        $error = new RuntimeException('Not saved', 0, new PDOException());

        self::assertSame('Not saved < PDOException: SQL error 0', self::message($error));
    }

    public function testKeepsWhatAProjectQuotes(): void
    {
        $error = new ValueError("The field 'start' must be before 'end'");

        self::assertSame("The field 'start' must be before 'end'", self::message($error));
        self::assertSame('Start (from) is late', self::message(new DateException('Start (from) is late')));
    }

    #[TestWith(['now hunter2'])]
    #[TestWith(['(hunter2)'])]
    #[TestWith([')hunter2'])]
    public function testHidesTheDateThatPhpRefused(string $date): void
    {
        try {
            self::fail('PHP reads this date: ' . new DateTimeImmutable()->modify($date)->format('c'));
        } catch (DateException $refusal) {
            $message = self::message($refusal);
            self::assertStringContainsString('modify(): Failed to parse time string [redacted]', $message);
            self::assertStringNotContainsString('hunter2', $message);
        }
    }

    /** @param Closure(): mixed $refused */
    #[DataProvider('valuesThatNoEnumHas')]
    public function testHidesTheValueThatAnEnumRefused(Closure $refused, string $enum): void
    {
        try {
            $refused();
            self::fail('The enum has this value.');
        } catch (ValueError $refusal) {
            self::assertSame("[redacted] is not a valid backing value for enum {$enum}", self::message($refusal));
        }
    }

    /** @return iterable<string, array{Closure(): mixed, class-string}> */
    public static function valuesThatNoEnumHas(): iterable
    {
        yield 'a text' => [static fn(): Level => Level::from('it\'s "hunter2"'), Level::class];
        yield 'a number' => [static fn(): Floor => Floor::from(-4821), Floor::class];
    }

    #[TestWith(['hunter2'])]
    #[TestWith([-48.21])]
    public function testHidesTheValueThatAMatchRefused(float|string $value): void
    {
        try {
            match ($value) {
                'known' => self::fail('The match has this value.'),
            };
        } catch (UnhandledMatchError $refusal) {
            self::assertSame('Unhandled match case [redacted]', self::message($refusal));
        }
    }

    private static function message(Throwable $error): string
    {
        return ExceptionFields::of($error)['exception.message'];
    }

    private static function failWith(string $password): RuntimeException
    {
        return new RuntimeException('Refused after ' . strlen($password) . ' characters');
    }
}
