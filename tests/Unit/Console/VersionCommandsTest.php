<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use InvalidArgumentException;
use Orbel\Console\Commands\VersionDeprecateCommand;
use Orbel\Console\Commands\VersionNewCommand;
use Orbel\Tests\Fixtures\CommandRun;
use Orbel\Tests\Fixtures\ProjectTestCase;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;

final class VersionCommandsTest extends ProjectTestCase
{
    private const string FILE = 'bootstrap/routes.php';

    public function testANewVersionServesTheDomainsOfTheLastOne(): void
    {
        self::assertSame(
            "Written: bootstrap/routes.php\nReplace in v3 only the routes that break clients; v2 keeps working.\n",
            CommandRun::passed(new VersionNewCommand($this->project), []),
        );
        self::assertStringContainsString(
            "    ->version(2, BookRoutes::all())\n    ->version(3, BookRoutes::all())\n    ->seeds('books');",
            $this->contents(self::FILE),
        );
    }

    public function testAVersionIsDeprecatedFromToday(): void
    {
        $sunset = gmdate('Y-m-d', time() + 86_400);
        $printed = CommandRun::passed(new VersionDeprecateCommand($this->project), ['2', '--sunset=' . $sunset]);

        self::assertStringEndsWith(
            "Each response of v2 now carries the headers Deprecation and Sunset, {$sunset}.\n",
            $printed,
        );
        self::assertStringContainsString(
            sprintf("BookRoutes::all())\n    ->deprecate(2, '%s', '%s')\n    ->seeds", gmdate('Y-m-d'), $sunset),
            $this->contents(self::FILE),
        );
    }

    public function testAVersionDeprecatedAgainKeepsItsFirstDay(): void
    {
        $command = new VersionDeprecateCommand($this->project);

        self::assertStringEndsWith(
            "Each response of v1 now carries the Deprecation header.\n",
            CommandRun::passed($command, ['1']),
        );
        self::assertStringContainsString(
            "    ->deprecate(1, '2027-01-01')\n    ->version(2, ",
            $this->contents(self::FILE),
        );
    }

    /**
     * @param list<string> $argv
     */
    #[TestWith([[], 'Give the version to deprecate: orbel version deprecate 1'])]
    #[TestWith([['v1'], 'Give the version to deprecate: orbel version deprecate 1'])]
    #[TestWith([['1', '--sunset=2020-01-01'], 'Give the day it stops answering, from today: --sunset=2027-07-01'])]
    #[TestWith([['1', '--sunset'], 'Give the day it stops answering, from today: --sunset=2027-07-01'])]
    public function testAWrongArgumentIsRefused(array $argv, string $message): void
    {
        $this->expectExceptionObject(new InvalidArgumentException($message));

        CommandRun::of(new VersionDeprecateCommand($this->project), $argv);
    }

    public function testAnUnknownVersionWritesNothing(): void
    {
        $this->expectExceptionObject(new RuntimeException(
            'bootstrap/routes.php has no version 9, written as ->version(1, UserRoutes::all()): nothing was written.',
        ));

        CommandRun::of(new VersionDeprecateCommand($this->project), ['9']);
    }

    public function testAFileWithoutAVersionHasNoneToStartFrom(): void
    {
        $this->write(self::FILE, '<?php return 1;');
        $this->expectExceptionMessage('bootstrap/routes.php has no version 1, written as');

        CommandRun::of(new VersionNewCommand($this->project), []);
    }

    public function testOutOfAProjectThereIsNoFileOfRoutes(): void
    {
        $this->expectExceptionObject(new RuntimeException(
            'There is no bootstrap/routes.php here: run the command at the root of the project.',
        ));

        CommandRun::of(new VersionNewCommand($this->project . '/src'), []);
    }
}
