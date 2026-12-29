<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability;

use LogicException;
use Orbel\Observability\HiddenFields;
use Orbel\Observability\Journal;
use Orbel\Observability\Level;
use Orbel\Observability\Log;
use Orbel\Observability\Program;
use PDOException;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class LogTest extends TestCase
{
    public function testSaysWhatHappenedAndWhichProgramWritesIt(): void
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
        Log::start(new Journal($reader->output(), lowest: Level::Debug));

        Log::debug('a', 'A');
        Log::info('b', 'B');
        Log::warn('c', 'C');
        Log::error('d', 'D');

        self::assertSame(['debug', 'info', 'warn', 'error'], array_column($reader->lines(), 'level'));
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

    public function testTheContextOfARequestDisappearsWithIt(): void
    {
        $reader = self::start();
        $answer = Log::during(['request_id' => 'demo-1'], static function (): string {
            Log::during(['parcel.id' => 'u-1'], static fn() => Log::info('a', 'A'));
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
            Log::during(['request_id' => 'demo-1'], static fn() => throw new LogicException('Broken'));
        } catch (LogicException) {
            Log::info('after', 'After');
        }

        self::assertArrayNotHasKey('request_id', self::line($reader));
    }

    public function testAFailureSaysItsWholeChainOfCauses(): void
    {
        $reader = self::start();
        Log::failure(new RuntimeException('No receipt', 0, new LogicException('No printer')));

        $line = self::line($reader);
        self::assertSame('error', $line['level'] ?? null);
        self::assertSame(RuntimeException::class, $line['exception.type'] ?? null);
        self::assertSame('No receipt < LogicException: No printer', $line['exception.message'] ?? null);
    }

    public function testAFailureNeverSaysWhatAFunctionReceived(): void
    {
        $reader = self::start();
        Log::failure(self::failWith('s3cr3t'));

        $text = $reader->text();
        self::assertStringContainsString('failWith', $text);
        self::assertStringNotContainsString('s3cr3t', $text);
    }

    public function testADatabaseFailureNeverQuotesARow(): void
    {
        $reader = self::start();
        Log::failure(new RuntimeException('Not saved', 0, new PDOException('Duplicate entry ada@example.com', 23000)));

        self::assertSame('Not saved < PDOException: SQL error 23000', self::line($reader)['exception.message'] ?? null);
    }

    #[TestDox('Hides the field $name')]
    #[TestWith(['password'])]
    #[TestWith(['customer.phone'])]
    #[TestWith(['customerPhone'])]
    #[TestWith(['Contact-Email'])]
    #[TestWith(['APIKey'])]
    #[TestWith(['card_number.last'])]
    #[TestWith(['birth_date'])]
    #[TestWith(['customer.birthDate'])]
    #[TestWith(['id'])]
    public function testHidesAPersonalOrSecretField(string $name): void
    {
        $reader = self::start(new HiddenFields('birth_date, id'));
        Log::info('customer.seen', 'Customer seen', [$name => 'v-7f3a']);

        self::assertSame('[redacted]', self::line($reader)[$name] ?? null);
    }

    #[TestDox('Shows the field $name, which only looks like a hidden one')]
    #[TestWith(['shipping.id'])]
    #[TestWith(['receipt.count'])]
    #[TestWith(['tokenized'])]
    public function testShowsAFieldThatOnlyLooksLikeAHiddenOne(string $name): void
    {
        $reader = self::start();
        Log::info('receipt.sent', 'Receipt sent', [$name => 'v-7f3a']);

        self::assertSame('v-7f3a', self::line($reader)[$name] ?? null);
    }

    public function testNeverHidesTheFieldsOfTheKernel(): void
    {
        $reader = self::start(new HiddenFields('id,service,name,type,message'));
        Log::during(['request_id' => 'demo-1'], static fn() => Log::failure(new LogicException('Broken')));

        $line = self::line($reader);
        self::assertSame(['demo-1', 'shop', 'failure', LogicException::class, 'Broken'], [
            $line['request_id'] ?? null,
            $line['service.name'] ?? null,
            $line['event.name'] ?? null,
            $line['exception.type'] ?? null,
            $line['exception.message'] ?? null,
        ]);
    }

    #[TestDox('Refuses $names as the name of a hidden field')]
    #[TestWith(['birth_date,'])]
    #[TestWith(['birth date'])]
    #[TestWith(['a|.*'])]
    public function testRefusesAHiddenNameThatIsNotOne(string $names): void
    {
        $this->expectExceptionMessage('LOG_HIDDEN_FIELDS');

        new HiddenFields($names);
    }

    public function testStopWritesWhatWaits(): void
    {
        $reader = self::start();
        Log::info('sys_shutdown', 'Stopped');
        Log::stop();

        self::assertCount(1, $reader->lines());
    }

    private static function start(HiddenFields $hidden = new HiddenFields()): Reader
    {
        $reader = Reader::open();
        Log::start(new Journal($reader->output(), new Program('shop', '1.4.0', 'local'), hidden: $hidden));

        return $reader;
    }

    /** @return array<mixed> */
    private static function line(Reader $reader): array
    {
        $lines = $reader->lines();
        self::assertCount(1, $lines);

        return $lines[0] ?? [];
    }

    private static function failWith(string $password): RuntimeException
    {
        return new RuntimeException('Refused after ' . strlen($password) . ' characters');
    }
}
