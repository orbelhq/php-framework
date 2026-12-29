<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability;

use Closure;
use LogicException;
use Orbel\Observability\ExceptionFields;
use Orbel\Observability\Level;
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

    public function testALongChainFitsInOneField(): void
    {
        $error = new LogicException('No printer');

        for ($causes = 1; $causes < 10; $causes++) {
            $error = new LogicException(str_repeat('x', 2_000), 0, $error);
        }

        self::assertLessThanOrEqual(1_024, strlen(self::message($error)));
        self::assertStringEndsWith('LogicException: No printer', self::message($error));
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
