<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use PHPUnit\Framework\Assert;

/**
 * A command run in the tests, with what it prints kept in memory.
 */
final readonly class CommandRun
{
    /**
     * @param list<string> $argv
     *
     * @return array{int, string} the exit code and what the command printed
     */
    public static function of(Command $command, array $argv): array
    {
        $stream = fopen('php://memory', 'w+');
        Assert::assertIsResource($stream);
        $exitCode = $command->run(Arguments::parse($argv), new Output($stream));
        rewind($stream);

        return [$exitCode, (string) stream_get_contents($stream)];
    }

    /**
     * @param list<string> $argv
     *
     * @return string what the command printed, once it passed
     */
    public static function passed(Command $command, array $argv): string
    {
        [$exitCode, $printed] = self::of($command, $argv);
        Assert::assertSame(0, $exitCode);

        return $printed;
    }
}
