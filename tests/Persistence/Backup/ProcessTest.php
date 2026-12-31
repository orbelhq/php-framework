<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Backup;

use Orbel\Persistence\Backup\Process;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ProcessTest extends TestCase
{
    public function testSaysWhatToInstall(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'orbel-missing-tool is not on this machine. Install the tools of the database (G5).',
        );

        new Process('orbel-missing-tool', 'the tools of the database')->run([]);
    }

    public function testSaysWhyTheToolRefused(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('sh refused: the disk is full');

        new Process('sh', 'a shell')->run(['-c', 'echo "the disk is full" >&2; exit 3']);
    }

    public function testStopsAToolThatDoesNotFinish(): void
    {
        $start = hrtime(true);

        try {
            new Process('sleep', 'a shell', secondsToFinish: 1)->run(['20']);
            self::fail('Nothing stopped it.');
        } catch (RuntimeException $refusal) {
            self::assertSame('sleep did not finish in 1 seconds.', $refusal->getMessage());
            self::assertLessThan(5, (hrtime(true) - $start) / 1_000_000_000);
        }
    }

    public function testRefusesAnInputThatCannotBeRead(): void
    {
        set_error_handler(static fn(): bool => true, E_WARNING);

        try {
            new Process('sh', 'a shell')->run(['-c', 'true'], '/nowhere/copy.sql');
            self::fail('This file does not exist.');
        } catch (RuntimeException $refusal) {
            self::assertSame('sh does not start.', $refusal->getMessage());
        } finally {
            restore_error_handler();
        }
    }

    #[DoesNotPerformAssertions]
    public function testGivesTheEnvironmentAndTheInput(): void
    {
        $script = 'test "$SECRET" = "open sesame" && test -n "$PATH" && grep -q "declare(strict_types=1)"';
        new Process('sh', 'a shell', ['SECRET' => 'open sesame'])->run(['-c', $script], __FILE__);
    }
}
