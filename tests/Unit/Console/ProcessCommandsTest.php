<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\Commands\ComposeCommand;
use Orbel\Console\Commands\ServeCommand;
use Orbel\Tests\Fixtures\CommandRun;
use Orbel\Tests\Fixtures\RecordingRunner;
use PHPUnit\Framework\TestCase;

final class ProcessCommandsTest extends TestCase
{
    public function testComposePassesItsOptionsToDocker(): void
    {
        $runner = new RecordingRunner();
        CommandRun::passed(new ComposeCommand($runner, 'up'), []);
        CommandRun::passed(new ComposeCommand($runner, 'logs'), ['api', '--tail=10', '--follow']);

        self::assertSame([
            ['docker', 'compose', 'up'],
            ['docker', 'compose', 'logs', '--tail=10', '--follow', 'api'],
        ], $runner->streamed);
    }

    public function testServeStartsPhpAtTheAddress(): void
    {
        $runner = new RecordingRunner();
        $printed = CommandRun::passed(new ServeCommand($runner), ['--port=9000', '--host']);

        self::assertSame("Orbel API on http://127.0.0.1:9000 (Ctrl+C to stop)\n", $printed);
        self::assertSame(
            [[PHP_BINARY, '-S', '127.0.0.1:9000', '-t', 'public', 'public/index.php']],
            $runner->streamed,
        );
    }
}
