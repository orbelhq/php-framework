<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability;

use InvalidArgumentException;
use Orbel\Observability\MemoryLimit;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MemoryLimitTest extends TestCase
{
    private string $groups = '';

    private string $usual = '';

    #[Override]
    protected function setUp(): void
    {
        $this->usual = (string) ini_get('memory_limit');
        $this->groups = sys_get_temp_dir() . '/groups-' . bin2hex(random_bytes(8));
        mkdir("{$this->groups}/memory", recursive: true);
    }

    #[Override]
    protected function tearDown(): void
    {
        ini_set('memory_limit', $this->usual);
        $files = ["{$this->groups}/memory.max", "{$this->groups}/memory/memory.limit_in_bytes"];
        array_map(unlink(...), array_filter($files, is_file(...)));
        rmdir("{$this->groups}/memory");
        rmdir($this->groups);
    }

    #[TestWith(['256MB', 268_435_456])]
    #[TestWith(['2GB', 2_147_483_648])]
    #[TestWith(['999999MB', 1_048_574_951_424])]
    public function testReadsTheGivenOne(string $given, int $bytes): void
    {
        file_put_contents("{$this->groups}/memory.max", '1048576');

        self::assertSame(['memory_limit_bytes' => $bytes], MemoryLimit::of($given, $this->groups)->fields());
    }

    #[TestWith(['memory.max', 268_435_456], 'the second version')]
    #[TestWith(['memory.max', 1_099_511_627_776], 'a terabyte')]
    #[TestWith(['memory/memory.limit_in_bytes', 268_435_456], 'the first version')]
    public function testReadsTheOneOfTheContainer(string $file, int $bytes): void
    {
        file_put_contents("{$this->groups}/{$file}", "{$bytes}\n");

        self::assertSame(['memory_limit_bytes' => $bytes], MemoryLimit::of('', $this->groups)->fields());
    }

    #[TestWith(['memory.max', "max\n"], 'the second version')]
    #[TestWith(['memory/memory.limit_in_bytes', "9223372036854771712\n"], 'the first version')]
    public function testSaysNothingForAContainerWithoutLimit(string $file, string $text): void
    {
        file_put_contents("{$this->groups}/{$file}", $text);

        self::assertSame([], MemoryLimit::of('', $this->groups)->fields());
    }

    public function testSaysNothingWithoutAContainer(): void
    {
        self::assertSame([], MemoryLimit::of('', $this->groups)->fields());
    }

    #[DataProvider('wrongTexts')]
    public function testRefusesAnotherText(string $given): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("MEMORY_LIMIT is written 256MB or 2GB, not \"{$given}\" (M1).");

        MemoryLimit::of($given);
    }

    /** @return iterable<string, array{string}> */
    public static function wrongTexts(): iterable
    {
        yield 'no unit' => ['256'];
        yield 'another unit' => ['256Mo'];
        yield 'zero' => ['0MB'];
        yield 'below zero' => ['-256MB'];
        yield 'small letters' => ['256mb'];
        yield 'a space' => ['256 MB'];
        yield 'a decimal' => ['1.5GB'];
        yield 'a new line' => ["256MB\n"];
        yield 'too large' => ['1000000GB'];
    }

    public function testLeavesHalfToTheOthers(): void
    {
        MemoryLimit::of('2GB')->apply();

        self::assertSame('1073741824', ini_get('memory_limit'));
    }

    public function testRefusesLessThanTheProgramUses(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The program already uses half of its memory limit. Give it a larger one (M1).');

        MemoryLimit::of('1MB')->apply();
    }

    public function testKeepsTheUsualOneOfPhpWithoutALimit(): void
    {
        MemoryLimit::of('', $this->groups)->apply();

        self::assertSame($this->usual, ini_get('memory_limit'));
    }
}
