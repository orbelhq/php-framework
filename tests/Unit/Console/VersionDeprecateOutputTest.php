<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\Arguments;
use Orbel\Console\Commands\VersionDeprecateCommand;
use Orbel\Console\Output;
use Orbel\Filesystem\Folders;
use Orbel\Http\Json;
use Orbel\Tests\Fixtures\ProjectFile;
use Override;
use PHPUnit\Framework\TestCase;

final class VersionDeprecateOutputTest extends TestCase
{
    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-versions-' . bin2hex(random_bytes(4));
        mkdir($this->project . '/routes', recursive: true);
        touch($this->project . '/routes/v1.php');
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->project);
    }

    public function testTheConfigKeepsEveryVersionInOrderWithItsDates(): void
    {
        $this->writeTwoDeprecatedVersions();

        $before = gmdate('Y-m-d');

        self::assertSame(
            "Updated: config/versions.php\n"
            . "Every v1 response now carries the Deprecation header and Sunset 2027-07-01.\n",
            $this->deprecate(['1', '--sunset=2027-07-01']),
        );
        self::assertContains(
            file_get_contents($this->project . '/config/versions.php'),
            [self::written($before), self::written(gmdate('Y-m-d'))],
        );
    }

    public function testWithoutSunsetOnlyTheDeprecationHeaderIsAnnounced(): void
    {
        $next = 'Every v1 response now carries the Deprecation header.';

        self::assertSame(
            ['files' => ['config/versions.php'], 'next' => $next],
            Json::decode($this->deprecate(['1', '--json'])),
        );
    }

    public function testAVersionDeprecatedBeforeKeepsItsDates(): void
    {
        $this->writeTwoDeprecatedVersions();
        touch($this->project . '/routes/v2.php');

        self::assertSame(
            "Updated: config/versions.php\n"
            . "Every v2 response now carries the Deprecation header and Sunset 2027-01-01.\n",
            $this->deprecate(['2']),
        );
        self::assertStringContainsString(
            "2 => ['deprecation' => '2026-02-01', 'sunset' => '2027-01-01'],",
            (string) file_get_contents($this->project . '/config/versions.php'),
        );
    }

    public function testANewSunsetReplacesTheOldOneAndKeepsTheDeprecationDate(): void
    {
        $this->writeTwoDeprecatedVersions();
        touch($this->project . '/routes/v2.php');
        $this->deprecate(['2', '--sunset=2099-09-01']);

        self::assertStringContainsString(
            "2 => ['deprecation' => '2026-02-01', 'sunset' => '2099-09-01'],",
            (string) file_get_contents($this->project . '/config/versions.php'),
        );
    }

    public function testASunsetBeforeALaterDeprecationIsRefused(): void
    {
        mkdir($this->project . '/config');
        file_put_contents(
            $this->project . '/config/versions.php',
            ProjectFile::config("['deprecated' => [1 => ['deprecation' => '2099-03-01', 'sunset' => null]]]"),
        );

        $this->expectExceptionMessage('Give the sunset date as YYYY-MM-DD, from today and from the deprecation');
        $this->deprecate(['1', '--sunset=2099-02-01']);
    }

    /**
     * @param list<string> $argv
     */
    private function deprecate(array $argv): string
    {
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);
        self::assertSame(
            0,
            new VersionDeprecateCommand($this->project)->run(Arguments::parse($argv), new Output($stream)),
        );

        return (string) stream_get_contents($stream, offset: 0);
    }

    private function writeTwoDeprecatedVersions(): void
    {
        mkdir($this->project . '/config');
        file_put_contents(
            $this->project . '/config/versions.php',
            ProjectFile::config("['deprecated' => [3 => ['deprecation' => '2026-03-01', 'sunset' => null], "
            . "2 => ['deprecation' => '2026-02-01', 'sunset' => '2027-01-01']]]"),
        );
    }

    private static function written(string $today): string
    {
        return "<?php\n\ndeclare(strict_types=1);\n\n"
            . "use Orbel\\Config\\Env;\n\n"
            . "// Written by orbel version:deprecate. Each response of a deprecated version carries the Deprecation\n"
            . "// header (RFC 9745) and, with a sunset date, the Sunset header (RFC 8594).\n"
            . "return static fn(Env \$env): array => [\n    'deprecated' => [\n"
            . sprintf("        1 => ['deprecation' => '%s', 'sunset' => '2027-07-01'],\n", $today)
            . "        2 => ['deprecation' => '2026-02-01', 'sunset' => '2027-01-01'],\n"
            . "        3 => ['deprecation' => '2026-03-01', 'sunset' => null],\n"
            . "    ],\n];\n";
    }
}
