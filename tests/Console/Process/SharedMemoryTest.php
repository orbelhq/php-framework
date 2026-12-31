<?php

declare(strict_types=1);

namespace Orbel\Tests\Console\Process;

use Orbel\Console\Process\SharedMemory;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class SharedMemoryTest extends TestCase
{
    private const string AUTOLOAD = __DIR__ . '/../../../vendor/autoload.php';

    private const string PROGRAM = <<<'PHP'
        <?php
        require $argv[1];
        Orbel\Console\Process\SharedMemory::open();
        echo json_encode([apcu_enabled(), $argv[2], getenv('PORT')]);
        PHP;

    public function testStartsTheSameProgramAgain(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'program-');
        file_put_contents($file, self::PROGRAM);
        $words = [PHP_BINARY, '-d', 'apc.enable_cli=0', $file, self::AUTOLOAD, 'worker'];

        self::assertSame('[true,"worker","8001"]', self::answerOf($words));
    }

    /** The words of FrankenPHP begin with the one that makes it run a program. */
    public function testStartsFrankenPhpAgain(): void
    {
        $folder = (string) tempnam(sys_get_temp_dir(), 'frankenphp-');
        unlink($folder);
        mkdir($folder);
        file_put_contents("{$folder}/frankenphp", "#!/bin/sh\necho \"$@\"\n");
        chmod("{$folder}/frankenphp", 0o700);
        $code = 'require $argv[1]; Orbel\Console\Process\SharedMemory::startAgain($argv[2], []);';

        self::assertStringStartsWith('php-cli ', self::answerOf([
            PHP_BINARY,
            '-r',
            $code,
            self::AUTOLOAD,
            "{$folder}/frankenphp",
        ]));
    }

    public function testKeepsTheFoldersThatTheMachineGave(): void
    {
        $folder = dirname(__DIR__, 3) . '/bin/shared-memory';

        self::assertSame(['PHP_INI_SCAN_DIR' => ":{$folder}"], SharedMemory::environment([]));
        self::assertSame(
            ['PHP_INI_SCAN_DIR' => "/etc/php:{$folder}"],
            SharedMemory::environment(['PHP_INI_SCAN_DIR' => '/etc/php']),
        );
    }

    public function testDoesNotStartAgainForEver(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('apc.enabled=1');

        SharedMemory::environment(SharedMemory::environment([]));
    }

    public function testSaysWhyTheProgramDoesNotStartAgain(): void
    {
        set_error_handler(static fn(): bool => true, E_WARNING);

        try {
            SharedMemory::startAgain('/nowhere/frankenphp', []);
        } catch (RuntimeException $error) {
            self::assertStringContainsString('No such file or directory', $error->getMessage());
        } finally {
            restore_error_handler();
        }
    }

    /** @param list<string> $command */
    private static function answerOf(array $command): string
    {
        $process = proc_open($command, [1 => ['pipe', 'w']], $pipes, env_vars: [...getenv(), 'PORT' => '8001']);

        self::assertIsResource($process);

        return (string) stream_get_contents($pipes[1] ?? self::fail('No answer.'));
    }
}
