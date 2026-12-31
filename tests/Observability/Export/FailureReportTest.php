<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability\Export;

use Orbel\Observability\Export\FailureReport;
use Orbel\Observability\Export\ServiceResource;
use Orbel\Tests\Observability\Reports;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

final class FailureReportTest extends TestCase
{
    public function testSaysWhichProgramFailed(): void
    {
        $report = self::read(FailureReport::of(new RuntimeException('The stock is unreadable.')));

        $expected = ['platform' => 'php', 'level' => 'error', 'release' => 'shop@1.4.0', 'environment' => 'staging'];
        self::assertSame($expected, array_intersect_key($report, $expected));
        self::assertEqualsWithDelta(microtime(true), $report['timestamp'] ?? 0, 5);
    }

    public function testSaysWhatFailed(): void
    {
        $exception = self::exceptionOf(new RuntimeException('The stock is unreadable.'));

        self::assertSame(RuntimeException::class, $exception['type'] ?? '');
        self::assertSame('The stock is unreadable.', $exception['value'] ?? '');
    }

    public function testGivesTheRequestAsTagsAndItsTrace(): void
    {
        $context = ['trace_id' => 't1', 'span_id' => 's1', 'http.route' => '/v1/orders', 'job.attempt' => 2];

        $report = self::read(FailureReport::of(new RuntimeException('a')), $context);

        self::assertSame(['http.route' => '/v1/orders', 'job.attempt' => '2'], $report['tags'] ?? []);
        self::assertSame(['trace' => ['trace_id' => 't1', 'span_id' => 's1']], $report['contexts'] ?? []);
    }

    public function testNamesTheFunctionThatHoldsEachLine(): void
    {
        $line = __LINE__ + 1;
        $frames = self::framesOf(self::failure());

        $expected = ['filename' => __FILE__, 'lineno' => $line, 'function' => self::class . '->' . __FUNCTION__];
        self::assertSame([...$expected, 'in_app' => true], $frames[count($frames) - 2] ?? []);
        self::assertSame(self::class . '::failure', array_last($frames)['function'] ?? '');
    }

    public function testTellsTheCodeOfAPackageApart(): void
    {
        self::assertFalse(self::framesOf(self::failure())[0]['in_app'] ?? null);
    }

    public function testKeepsTheEndOfALongStack(): void
    {
        $frames = self::framesOf(self::deepFailure(500));

        self::assertCount(101, $frames);
        self::assertSame(self::class . '::failure', array_last($frames)['function'] ?? '');
    }

    public function testWritesNoZeroByte(): void
    {
        $nameless = new class ("a\0b") extends RuntimeException {};

        self::assertStringNotContainsString('\u0000', FailureReport::of($nameless)->text(new ServiceResource(), []));
    }

    public function testReportsAFatalError(): void
    {
        $last = ['type' => E_ERROR, 'message' => 'Allowed memory size', 'file' => '/app/src/A.php', 'line' => 7];

        $exception = Reports::exceptionIn(self::read(FailureReport::ofAFatalError($last)));

        $frame = ['filename' => '/app/src/A.php', 'lineno' => 7, 'function' => '', 'in_app' => true];
        self::assertSame(['frames' => [$frame]], $exception['stacktrace'] ?? []);
    }

    public function testCutsALongFatalError(): void
    {
        $last = ['type' => E_ERROR, 'message' => str_repeat('a', 100_000), 'file' => '/app/src/A.php', 'line' => 7];

        $exception = Reports::exceptionIn(self::read(FailureReport::ofAFatalError($last)));

        self::assertSame(str_repeat('a', 1_024), $exception['value'] ?? '');
    }

    public function testReportsAnEndWithoutAnError(): void
    {
        $exception = Reports::exceptionIn(self::read(FailureReport::ofAFatalError(null)));

        self::assertArrayNotHasKey('stacktrace', $exception);
    }

    private static function failure(): RuntimeException
    {
        return new RuntimeException('a');
    }

    private static function deepFailure(int $depth): RuntimeException
    {
        return $depth === 0 ? self::failure() : self::deepFailure($depth - 1);
    }

    /** @return list<array<mixed>> */
    private static function framesOf(Throwable $error): array
    {
        $stack = (array) (self::exceptionOf($error)['stacktrace'] ?? []);
        $frames = array_values((array) ($stack['frames'] ?? []));

        return array_map(static fn(mixed $frame): array => (array) $frame, $frames);
    }

    /** @return array<mixed> */
    private static function exceptionOf(Throwable $error): array
    {
        return Reports::exceptionIn(self::read(FailureReport::of($error)));
    }

    /**
     * @param array<string, mixed> $context
     * @return array<mixed>
     */
    private static function read(FailureReport $report, array $context = []): array
    {
        $text = $report->text(new ServiceResource('shop', '1.4.0', 'staging'), $context);

        return (array) json_decode($text, associative: true, flags: JSON_THROW_ON_ERROR);
    }
}
