<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Orbel\Config\Config;
use Orbel\Config\Env;
use Orbel\Console\ApiRoutes;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Commands\VersionDeprecateCommand;
use Orbel\Console\Commands\VersionNewCommand;
use Orbel\Console\Output;
use Orbel\Filesystem\Folders;
use Orbel\Foundation\Application;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\ProjectFile;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class VersionCommandsTest extends TestCase
{
    private const array SAME_DAY = ['deprecation' => '2026-12-19', 'sunset' => '2026-12-19'];

    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-versions-' . bin2hex(random_bytes(4));
        mkdir($this->project . '/routes', recursive: true);
        file_put_contents(
            $this->project . '/routes/v1.php',
            ProjectFile::routes("\$router->get('/ping', static fn (): array => ['pong' => true]);"),
        );
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->project);
    }

    public function testNewCopiesTheLastVersion(): void
    {
        self::assertSame(
            "Written: routes/v2.php\nChange in v2 only what breaks clients; v1 keeps working.\n",
            $this->execute(new VersionNewCommand($this->project), []),
        );
        $this->execute(new VersionNewCommand($this->project), []);

        self::assertFileEquals($this->project . '/routes/v1.php', $this->project . '/routes/v3.php');
    }

    public function testNewCopiesTheRoutesFileOfEachDomain(): void
    {
        mkdir($this->project . '/routes/v1');
        file_put_contents($this->project . '/routes/v1/users.php', ProjectFile::routes());

        self::assertSame(
            "Written: routes/v2.php, routes/v2/users.php\nChange in v2 only what breaks clients; v1 keeps working.\n",
            $this->execute(new VersionNewCommand($this->project), []),
        );
        self::assertFileEquals($this->project . '/routes/v1/users.php', $this->project . '/routes/v2/users.php');
    }

    public function testNewListsTheDomainsOfTheLastVersion(): void
    {
        unlink($this->project . '/routes/v1.php');
        $routes = new ApiRoutes($this->project);
        $routes->write($routes->with('Users', 1));

        self::assertSame(
            "Written: routes/api.php\nChange in v2 only what breaks clients; v1 keeps working.\n",
            $this->execute(new VersionNewCommand($this->project), []),
        );
        self::assertSame([1, 2], $routes->versions());
    }

    public function testNewNeedsAFirstVersion(): void
    {
        unlink($this->project . '/routes/v1.php');

        $this->expectException(RuntimeException::class);
        $this->execute(new VersionNewCommand($this->project), []);
    }

    public function testDeprecateAnnouncesTheVersionAndItsSunsetInItsResponses(): void
    {
        $before = self::today();

        $v1 = $this->deprecateTwoVersions()->get('/v1/ping');

        self::assertContains($v1->header('Deprecation'), [$before, self::today()]);
        self::assertSame('Thu, 01 Jul 2027 00:00:00 GMT', $v1->header('Sunset'));
    }

    public function testDeprecateWithoutSunsetAnnouncesOnlyTheDeprecation(): void
    {
        $v2 = $this->deprecateTwoVersions()->get('/v2/ping');

        self::assertSame('', $v2->header('Sunset'));
        self::assertNotSame('', $v2->header('Deprecation'));
    }

    public function testDeprecateWritesTheVersionInTheConfig(): void
    {
        $this->deprecateTwoVersions();

        self::assertStringContainsString(
            "1 => ['deprecation' => '",
            (string) file_get_contents($this->project . '/config/versions.php'),
        );
    }

    public function testDeprecateDropsTheEntriesOfTheConfigThatAreNotDates(): void
    {
        mkdir($this->project . '/config');
        file_put_contents(
            $this->project . '/config/versions.php',
            ProjectFile::config("['deprecated' => [3 => 'soon', 4 => ['sunset' => '2027-07-01'], "
            . "5 => ['deprecation' => '2026-02-30'], 6 => ['deprecation' => '2026-12-19', 'sunset' => 'later'], "
            . "7 => ['deprecation' => '2026-12-19', 'sunset' => '2026-12-18'], "
            . "8 => ['deprecation' => '2026-12-19', 'sunset' => '2026-12-19']]]"),
        );

        $before = gmdate('Y-m-d');
        $this->execute(new VersionDeprecateCommand($this->project), ['1']);
        $config = Config::load($this->project . '/config', new Env([]))->get('versions');

        self::assertIsArray($config);
        self::assertContains($config, [
            ['deprecated' => [1 => ['deprecation' => $before, 'sunset' => null], 8 => self::SAME_DAY]],
            ['deprecated' => [1 => ['deprecation' => gmdate('Y-m-d'), 'sunset' => null], 8 => self::SAME_DAY]],
        ]);
    }

    public function testDeprecateReadsTheConfigWithTheEnvOfTheProject(): void
    {
        mkdir($this->project . '/config');
        file_put_contents($this->project . '/.env', "V8_SUNSET=2026-12-19\n");
        file_put_contents(
            $this->project . '/config/versions.php',
            ProjectFile::config(
                "['deprecated' => [8 => ['deprecation' => '2026-12-19', 'sunset' => \$env->get('V8_SUNSET')]]]",
            ),
        );

        $this->execute(new VersionDeprecateCommand($this->project), ['1']);

        $versions = Config::load($this->project . '/config', new Env([]))->get('versions.deprecated');
        self::assertIsArray($versions);
        self::assertSame(self::SAME_DAY, $versions[8] ?? null);
    }

    #[TestWith(['3'])]
    #[TestWith(['01'])]
    public function testDeprecateRefusesAnUnknownVersion(string $version): void
    {
        $this->expectExceptionObject(new InvalidArgumentException(
            sprintf('No routes for v%s: give an existing version, such as 1.', $version),
        ));
        $this->execute(new VersionDeprecateCommand($this->project), [$version]);
    }

    #[TestWith(['July'])]
    #[TestWith(['2027-02-30'])]
    #[TestWith(['2020-01-01'])]
    public function testDeprecateRefusesAnInvalidSunset(string $sunset): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->execute(new VersionDeprecateCommand($this->project), ['1', '--sunset=' . $sunset]);
    }

    /**
     * @param list<string> $argv
     */
    private function execute(Command $command, array $argv): string
    {
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);
        self::assertSame(0, $command->run(Arguments::parse($argv), new Output($stream)));
        rewind($stream);

        return (string) stream_get_contents($stream);
    }

    /**
     * The `Deprecation` header of a version deprecated today: a run across midnight UTC may see either day.
     */
    private static function today(): string
    {
        return '@' . new DateTimeImmutable('today', new DateTimeZone('UTC'))->getTimestamp();
    }

    private function deprecateTwoVersions(): TestClient
    {
        $this->execute(new VersionNewCommand($this->project), []);
        $this->execute(new VersionDeprecateCommand($this->project), ['2']);
        $this->execute(new VersionDeprecateCommand($this->project), ['1', '--sunset=2027-07-01']);

        return new TestClient(Application::create($this->project));
    }
}
