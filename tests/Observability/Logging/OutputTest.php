<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability\Logging;

use Orbel\Observability\Logging\Output;
use Orbel\Tests\Observability\Reader;
use PHPUnit\Framework\TestCase;

final class OutputTest extends TestCase
{
    private const string LINE = "a line of the log\n";

    public function testWritesEachLineAtOnce(): void
    {
        $reader = Reader::open();

        $reader->output()->write(self::LINE);

        self::assertSame(self::LINE, $reader->text());
    }

    public function testWritesOnTheStandardOutputOfTheProgram(): void
    {
        $code = 'require "vendor/autoload.php"; Orbel\Observability\Logging\Output::standard()->write("a line\n");';
        $process = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w']], $pipes, dirname(__DIR__, 3));
        self::assertIsResource($process);
        $output = $pipes[1] ?? null;
        self::assertIsResource($output);

        self::assertSame("a line\n", stream_get_contents($output));
        proc_close($process);
    }

    public function testOpensTheStandardOutput(): void
    {
        $output = Output::standard();
        $output->write('');
        $output->close();
        stream_set_blocking(STDOUT, true);

        self::assertSame(0, $output->dropped);
    }

    public function testKeepsTheLinesThatNobodyReadsYet(): void
    {
        $reader = Reader::open();
        $output = $reader->output();
        $line = str_repeat('x', 4_095) . "\n";

        array_map($output->write(...), array_fill(0, 60, $line));
        $text = self::readAll($reader, $output);

        self::assertSame(0, $output->dropped);
        self::assertSame(str_repeat($line, 60) . self::LINE, $text);
    }

    public function testLosesAndCountsTheLinesThatDoNotFit(): void
    {
        $output = new Output(self::open('/dev/full'));

        array_map($output->write(...), array_fill(0, 65, str_repeat('x', 4_095) . "\n"));

        self::assertSame(1, $output->dropped);
    }

    public function testGoesOnWhenTheReaderLeaves(): void
    {
        $reader = Reader::open();
        $output = $reader->output();
        $reader->close();

        $output->write(self::LINE);
        $output->close();

        self::assertSame(1, $output->dropped);
    }

    public function testCountsALostLineOnceWhenItClosesTwice(): void
    {
        $output = new Output(self::open('/dev/full'));

        $output->write(self::LINE);
        $output->close();
        $output->close();

        self::assertSame(1, $output->dropped);
    }

    public function testLeavesATerminalAsTheShellNeedsIt(): void
    {
        $process = proc_open(['cat'], [['pty'], ['pty'], ['pty']], $pipes);
        self::assertIsResource($process);
        $terminal = $pipes[1] ?? null;
        self::assertIsResource($terminal);

        new Output($terminal);

        self::assertTrue(stream_get_meta_data($terminal)['blocked']);
        proc_terminate($process);
    }

    public function testDoesNotWaitForAReaderThatNeverComes(): void
    {
        $output = Reader::open()->output();
        $start = microtime(true);

        array_map($output->write(...), array_fill(0, 1_000, str_repeat('x', 4_095) . "\n"));
        self::assertLessThan(0.5, microtime(true) - $start);

        $output->close();
        self::assertLessThan(2.0, microtime(true) - $start);
    }

    private static function readAll(Reader $reader, Output $output): string
    {
        $text = $reader->text();
        $output->write(self::LINE);

        for ($last = null; $last !== ''; $text .= $last) {
            $last = $reader->text();
            $output->close();
        }

        return $text;
    }

    /** @return resource */
    private static function open(string $path): mixed
    {
        $stream = fopen($path, 'a');
        self::assertIsResource($stream);

        return $stream;
    }
}
