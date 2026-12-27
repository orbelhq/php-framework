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
    private const string FILE = 'bootstrap/app.php';

    public function testANewVersionAnswersAsTheLastOne(): void
    {
        self::assertSame(
            "Written: bootstrap/app.php\n"
                . "v3 answers as v2: write UserV3Routes for a domain that changes. v2 keeps working.\n",
            CommandRun::passed(new VersionNewCommand($this->project), []),
        );
        self::assertStringEndsWith(
            "=> \$app\n    ->versions(3)\n    ->deprecate(1, '2027-01-01', '2027-07-01');\n",
            $this->contents(self::FILE),
        );
    }

    public function testTheSecondVersionIsOpenedFirst(): void
    {
        $this->write(self::FILE, "<?php return static fn(\$app) => \$app\n    ->throttle(60, 60);");
        CommandRun::passed(new VersionNewCommand($this->project), []);

        self::assertStringEndsWith("=> \$app\n    ->versions(2)\n    ->throttle(60, 60);", $this->contents(self::FILE));
    }

    public function testACommentIsLeftAsItIs(): void
    {
        $this->write(self::FILE, "<?php // ->versions(5)\nreturn static fn(\$app) => \$app->throttle(60, 60);");
        CommandRun::passed(new VersionNewCommand($this->project), []);

        self::assertSame(
            "<?php // ->versions(5)\n"
                . "return static fn(\$app) => \$app\n    ->versions(2)\n    ->throttle(60, 60);",
            $this->contents(self::FILE),
        );
    }

    #[TestWith(["version: 1, since: '2027-01-01'"])]
    #[TestWith(['1, "2027-01-01"'])]
    public function testADeprecationOfAnotherFormIsLeftAsItIs(string $arguments): void
    {
        $this->write(self::FILE, "<?php return static fn(\$app) => \$app->versions(2)->deprecate({$arguments});");
        $this->expectExceptionObject(new RuntimeException(sprintf(
            "bootstrap/app.php deprecates version 1 in another form than ->deprecate(1, '%s'): nothing was written.",
            gmdate('Y-m-d'),
        )));

        CommandRun::of(new VersionDeprecateCommand($this->project), ['1']);
    }

    public function testAVersionIsDeprecatedFromToday(): void
    {
        $sunset = gmdate('Y-m-d', time() + 86_400);
        $printed = CommandRun::passed(new VersionDeprecateCommand($this->project), ['2', '--sunset=' . $sunset]);

        self::assertStringEndsWith(
            "Each response of v2 now carries the headers Deprecation and Sunset, {$sunset}.\n",
            $printed,
        );
        self::assertStringEndsWith(
            sprintf("    ->versions(2)\n    ->deprecate(2, '%s', '%s')\n", gmdate('Y-m-d'), $sunset)
                . "    ->deprecate(1, '2027-01-01', '2027-07-01');\n",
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
        self::assertStringEndsWith(
            "=> \$app\n    ->versions(2)\n    ->deprecate(1, '2027-01-01');\n",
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

    public function testAVersionThatIsNotOpenWritesNothing(): void
    {
        $this->expectExceptionObject(new RuntimeException('The last version is 2: nothing was written.'));

        CommandRun::of(new VersionDeprecateCommand($this->project), ['9']);
    }

    public function testAFileOfAnotherFormIsLeftAsItIs(): void
    {
        $this->write(self::FILE, '<?php return 1;');
        $this->expectExceptionObject(new RuntimeException(
            'bootstrap/app.php does not return static fn(Application $app): Application => $app...: nothing was '
                . 'written.',
        ));

        CommandRun::of(new VersionNewCommand($this->project), []);
    }

    public function testOutOfAProjectThereIsNoFileToWrite(): void
    {
        $this->expectExceptionObject(new RuntimeException(
            'There is no bootstrap/app.php here: run the command at the root of the project.',
        ));

        CommandRun::of(new VersionNewCommand($this->project . '/src'), []);
    }
}
