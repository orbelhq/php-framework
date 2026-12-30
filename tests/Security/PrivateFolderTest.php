<?php

declare(strict_types=1);

namespace Orbel\Tests\Security;

use Orbel\Security\PrivateFolder;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;
use SplFileObject;

final class PrivateFolderTest extends TestCase
{
    public function testGivesAFolderThatOnlyItsUserOpens(): void
    {
        $folder = PrivateFolder::in(self::temporary());

        self::assertSame(0o700, fileperms($folder) & 0o777);
        self::assertSame($folder, PrivateFolder::in(dirname($folder)));
    }

    public function testRefusesAFolderThatEverybodyCanOpen(): void
    {
        $folder = PrivateFolder::in(self::temporary());
        chmod($folder, 0o755);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("{$folder} is not a private folder.");

        PrivateFolder::in(dirname($folder));
    }

    public function testRefusesALinkToAPrivateFolder(): void
    {
        $folder = PrivateFolder::in(self::temporary());
        $temporary = self::temporary();
        symlink($folder, "{$temporary}/" . basename($folder));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('is not a private folder.');

        PrivateFolder::in($temporary);
    }

    public function testDoesNotWaitForeverForAnotherProgram(): void
    {
        $other = new SplFileObject((string) new ReflectionClass(PrivateFolder::class)->getFileName());
        $other->flock(LOCK_SH);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Another program keeps');

        PrivateFolder::in(self::temporary());
    }

    public function testGivesTheSameFolderToProgramsThatStartTogether(): void
    {
        $code = 'require $argv[1]; $start = fopen($argv[2], "r"); echo "ready"; flock($start, LOCK_SH);'
            . 'Orbel\Security\PrivateFolder::in(dirname($argv[2]));';
        $start = self::temporary() . '/start';
        $command = [PHP_BINARY, '-d', 'display_errors=1', '-r', $code, __DIR__ . '/../../vendor/autoload.php', $start];
        $signal = new SplFileObject($start, 'c');
        $signal->flock(LOCK_EX);
        [$programs, $outputs] = [[], []];

        foreach (range(1, 12) as $number) {
            $program = proc_open($command, [1 => ['pipe', 'w']], $pipes);
            $programs[$number] = $program === false ? self::fail() : $program;
            $outputs[$number] = $pipes[1] ?? self::fail();
            self::assertSame('ready', fread($outputs[$number], 5));
        }

        $signal->flock(LOCK_UN);
        self::assertSame('', implode('', array_map(stream_get_contents(...), $outputs)));
        self::assertSame([0], array_values(array_unique(array_map(proc_close(...), $programs))));
    }

    private static function temporary(): string
    {
        $folder = sys_get_temp_dir() . '/orbel-' . bin2hex(random_bytes(8));
        mkdir($folder);

        return $folder;
    }
}
