<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability;

use Orbel\Observability\Journal;
use Orbel\Observability\Level;
use Orbel\Observability\Log;
use Orbel\Observability\StandardLogger;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\InvalidArgumentException;
use Psr\Log\LogLevel;
use RuntimeException;
use stdClass;

final class StandardLoggerTest extends TestCase
{
    #[TestDox('Writes the level $theirs as $ours')]
    #[TestWith([LogLevel::EMERGENCY, 'error'])]
    #[TestWith([LogLevel::ALERT, 'error'])]
    #[TestWith([LogLevel::CRITICAL, 'error'])]
    #[TestWith([LogLevel::ERROR, 'error'])]
    #[TestWith([LogLevel::WARNING, 'warn'])]
    #[TestWith([LogLevel::NOTICE, 'info'])]
    #[TestWith([LogLevel::INFO, 'info'])]
    #[TestWith([LogLevel::DEBUG, 'debug'])]
    public function testWritesTheEightLevelsWithFour(string $theirs, string $ours): void
    {
        $reader = self::start();

        new StandardLogger()->log($theirs, 'A file was sent');

        self::assertSame([$ours], array_column($reader->lines(), 'level'));
    }

    public function testKeepsTheValuesOutOfTheMessage(): void
    {
        $reader = self::start();

        $context = ['file' => 'f-1', 'token' => 'abc', 3 => 'third', 'client' => new stdClass()];
        new StandardLogger()->info('File {file} sent', $context);

        $line = $reader->lines()[0] ?? [];
        self::assertSame('File {file} sent', $line['message'] ?? null);
        self::assertSame('library.message', $line['event.name'] ?? null);
        self::assertSame(['f-1', 'third'], [$line['file'] ?? null, $line['context.3'] ?? null]);
        self::assertSame(['[redacted]', '[redacted]'], [$line['token'] ?? null, $line['client'] ?? null]);
    }

    public function testWritesTheWholeCauseOfAnException(): void
    {
        $reader = self::start();

        new StandardLogger()->error('Not sent', ['exception' => new RuntimeException('The line is cut.')]);

        $line = $reader->lines()[0] ?? [];
        self::assertSame(RuntimeException::class, $line['exception.type'] ?? null);
        self::assertSame('The line is cut.', $line['exception.message'] ?? null);
        self::assertArrayNotHasKey('exception', $line);
    }

    public function testAcceptsAnExceptionThatIsNotOne(): void
    {
        $reader = self::start();

        new StandardLogger()->error('Not sent', ['exception' => 'no answer']);

        self::assertSame(['no answer'], array_column($reader->lines(), 'exception'));
    }

    #[TestDox('Refuses the level $level, which the standard does not have')]
    #[TestWith(['loud'])]
    #[TestWith([7])]
    public function testRefusesALevelThatTheStandardDoesNotHave(int|string $level): void
    {
        $this->expectException(InvalidArgumentException::class);

        new StandardLogger()->log($level, 'A');
    }

    private static function start(): Reader
    {
        $reader = Reader::open();
        Log::start(new Journal($reader->output(), lowest: Level::Debug));

        return $reader;
    }
}
