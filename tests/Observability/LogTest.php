<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability;

use DateTimeImmutable;
use LogicException;
use Orbel\Observability\Export\ServiceResource;
use Orbel\Observability\Log;
use Orbel\Observability\Logging\HiddenFields;
use Orbel\Observability\Logging\Level;
use Orbel\Observability\Logging\Logger;
use Orbel\Observability\Logging\Output;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class LogTest extends TestCase
{
    public function testSaysWhatHappenedAndWhichServiceWritesIt(): void
    {
        $reader = self::start();
        Log::info('receipt.sent', 'Receipt sent', ['receipt.id' => 'r-1']);

        $line = self::line($reader);
        $time = $line['timestamp'] ?? null;
        unset($line['timestamp']);
        self::assertIsString($time);
        self::assertMatchesRegularExpression('/\A\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\.\d{3}Z\z/', $time);
        self::assertSame([
            'level' => 'info',
            'message' => 'Receipt sent',
            'event.name' => 'receipt.sent',
            'service.name' => 'shop',
            'service.version' => '1.4.0',
            'deployment.environment.name' => 'local',
            'receipt.id' => 'r-1',
        ], $line);
    }

    public function testWritesTheFourLevels(): void
    {
        $reader = self::start();
        Log::start(new Logger($reader->output(), lowest: Level::Debug));

        Log::debug('a', 'A');
        Log::info('b', 'B');
        Log::warn('c', 'C');
        Log::error('d', 'D');

        self::assertSame(['debug', 'info', 'warn', 'error'], array_column($reader->lines(), 'level'));
    }

    public function testReportsAFailureThatNobodyExpected(): void
    {
        $reports = Reports::ofTheLogs();

        Log::exception(new LogicException('The stock is unreadable.'));
        Log::fatalError(null);
        Log::error('receipt.lost', 'Receipt lost');

        self::assertSame('The stock is unreadable.', $reports->messages()[0] ?? '');
        self::assertTrue($reports->export->isEmpty());
    }

    public function testWritesNoDetailByDefault(): void
    {
        $reader = self::start();
        Log::debug('cache.missed', 'Cache missed');

        self::assertSame('', $reader->text());
    }

    public function testAFieldNeverReplacesTheNameOfTheFact(): void
    {
        $reader = self::start();
        Log::info('receipt.sent', 'Receipt sent', ['level' => 'error', 'service.name' => 'other']);

        $line = self::line($reader);
        self::assertSame(['info', 'shop'], [$line['level'] ?? null, $line['service.name'] ?? null]);
    }

    public function testAFieldNeverReplacesTheTime(): void
    {
        $reader = self::start();
        Log::info('receipt.sent', 'Receipt sent', ['timestamp' => '1999-01-01T00:00:00.000Z']);

        self::assertNotSame('1999-01-01T00:00:00.000Z', self::line($reader)['timestamp'] ?? null);
    }

    public function testWritesTheTimeInUtc(): void
    {
        $zone = date_default_timezone_get();
        date_default_timezone_set('Asia/Tokyo');
        $reader = self::start();
        Log::info('receipt.sent', 'Receipt sent');
        date_default_timezone_set($zone);

        $time = self::line($reader)['timestamp'] ?? null;
        self::assertIsString($time);
        self::assertEqualsWithDelta(microtime(true), (float) new DateTimeImmutable($time)->format('U.v'), 5.0);
    }

    #[TestDox('Accepts the field $name, which PHP turns into a number')]
    #[TestWith(['5'])]
    public function testAcceptsAFieldWhoseNameIsANumber(string $name): void
    {
        $reader = self::start();
        Log::info('receipt.sent', 'Receipt sent', [$name => 'five']);

        self::assertSame('five', self::line($reader)[$name] ?? null);
    }

    public function testTheContextOfARequestDisappearsWithIt(): void
    {
        $reader = self::start();
        $answer = Log::withContext(['request_id' => 'demo-1'], static function (): string {
            Log::withContext(['parcel.id' => 'u-1'], static fn() => Log::info('a', 'A'));
            Log::info('b', 'B');

            return 'done';
        });
        Log::info('c', 'C');

        $lines = $reader->lines();
        self::assertSame('done', $answer);
        self::assertSame(['demo-1', 'demo-1'], array_column($lines, 'request_id'));
        self::assertSame(['u-1'], array_column($lines, 'parcel.id'));
    }

    public function testTheContextOfAFailedRequestDisappearsToo(): void
    {
        $reader = self::start();

        try {
            Log::withContext(['request_id' => 'demo-1'], static fn() => throw new LogicException('Broken'));
        } catch (LogicException) {
            Log::info('after', 'After');
        }

        self::assertArrayNotHasKey('request_id', self::line($reader));
    }

    public function testNeverHidesTheFieldsOfTheCore(): void
    {
        $reader = self::start(new HiddenFields('id,service,name,type,message'));
        Log::withContext(['request_id' => 'demo-1'], static fn() => Log::exception(new LogicException('Broken')));

        $line = self::line($reader);
        self::assertSame(['demo-1', 'shop', 'exception', LogicException::class, 'Broken'], [
            $line['request_id'] ?? null,
            $line['service.name'] ?? null,
            $line['event.name'] ?? null,
            $line['exception.type'] ?? null,
            $line['exception.message'] ?? null,
        ]);
    }

    public function testWritesAFailureAsAnError(): void
    {
        $reader = self::start();
        Log::exception(new LogicException('Broken'));

        $line = self::line($reader);
        self::assertSame(['error', 'exception', 'Broken'], [
            $line['level'] ?? null,
            $line['event.name'] ?? null,
            $line['exception.message'] ?? null,
        ]);
    }

    public function testSaysThatTheMessageOfAFailureIsCut(): void
    {
        $reader = self::start();
        Log::exception(new LogicException(str_repeat('x', 2_000)));

        self::assertTrue(self::line($reader)['truncated'] ?? null);
    }

    public function testStopCountsTheLinesThatNobodyTook(): void
    {
        $full = fopen('/dev/full', 'w');
        self::assertIsResource($full);
        $output = new Output($full);
        Log::start(new Logger($output));

        Log::info('sys_shutdown', 'Stopped');
        Log::stop();

        self::assertSame(1, $output->dropped);
    }

    public function testCountsTheLinesOfEachLevelAndTheOnesThatAreLost(): void
    {
        apcu_clear_cache();
        Reader::ofTheLogs();
        Log::warn('order.late', 'An order is late');
        Log::debug('order.read', 'Nobody asked for this level');

        array_map(static fn() => Log::info('order.paid', str_repeat('x', 1_000)), range(1, 1_000));

        $text = ProgramPage::text();
        self::assertStringContainsString("log_lines_total{level=\"warn\"} 1\n", $text);
        self::assertStringNotContainsString('debug', $text);
        preg_match_all('/^log_(?:lines|dropped)_total\{level="info"\} (\d+)$/m', $text, $counts);
        self::assertSame(1_000, array_sum($counts[1]));
        self::assertNotContains('0', $counts[1]);
    }

    private static function start(HiddenFields $hidden = new HiddenFields()): Reader
    {
        $reader = Reader::open();
        Log::start(new Logger($reader->output(), new ServiceResource('shop', '1.4.0', 'local'), hidden: $hidden));

        return $reader;
    }

    /** @return array<mixed> */
    private static function line(Reader $reader): array
    {
        $lines = $reader->lines();
        self::assertCount(1, $lines);

        return $lines[0] ?? [];
    }
}
