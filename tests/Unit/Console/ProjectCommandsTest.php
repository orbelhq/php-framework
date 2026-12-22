<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Commands\AboutCommand;
use Orbel\Console\Commands\ComposeCommand;
use Orbel\Console\Output;
use Orbel\Console\SystemRunner;
use Orbel\Filesystem\Folders;
use Orbel\Foundation\Application;
use Orbel\Http\Json;
use Orbel\Tests\Fixtures\ProjectFile;
use Override;
use PHPUnit\Framework\TestCase;

final class ProjectCommandsTest extends TestCase
{
    private string $project;

    private string $path = '';

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-project-' . bin2hex(random_bytes(4));
        mkdir($this->project . '/routes', recursive: true);
    }

    #[Override]
    protected function tearDown(): void
    {
        if ($this->path !== '') {
            putenv('PATH=' . $this->path);
        }
        Folders::remove($this->project);
    }

    public function testAboutShowsTheVersionsAndSettings(): void
    {
        $this->writeDebugProject();

        self::assertSame([
            'orbel' => Application::VERSION,
            'php' => PHP_VERSION,
            'environment' => 'local',
            'debug' => true,
            'database' => 'sqlite',
            'routes' => 1,
        ], Json::decode($this->execute(new AboutCommand($this->project), ['--json'])));
        self::assertStringContainsString(
            "environment  local\ndebug        yes\n",
            $this->execute(new AboutCommand($this->project), []),
        );
    }

    public function testAboutShowsDebugOffWhereItIsIgnored(): void
    {
        $this->writeDebugProject('staging');

        self::assertStringContainsString(
            "environment  staging\ndebug        no\n",
            $this->execute(new AboutCommand($this->project), []),
        );
    }

    public function testComposeCommandsPassTheirArgumentsToDockerCompose(): void
    {
        $this->fakeDocker();
        $runner = new SystemRunner($this->project);

        $this->execute(new ComposeCommand($runner, 'logs'), ['--follow', '--tail=20', 'api']);
        self::assertStringEqualsFile($this->project . '/called', "compose logs --follow --tail=20 api\n");

        $this->execute(new ComposeCommand($runner, 'down'), []);
        self::assertStringEqualsFile($this->project . '/called', "compose down\n");
    }

    /**
     * A project with `APP_DEBUG=true` and one route.
     */
    private function writeDebugProject(string $environment = 'local'): void
    {
        file_put_contents($this->project . '/.env', "APP_ENV={$environment}\nAPP_DEBUG=true\n");
        mkdir($this->project . '/config');
        file_put_contents(
            $this->project . '/config/app.php',
            ProjectFile::config("['env' => \$env->get('APP_ENV', 'production'), 'debug' => \$env->bool('APP_DEBUG')]"),
        );
        file_put_contents(
            $this->project . '/routes/v1.php',
            ProjectFile::routes("\$router->get('/ping', static fn (): array => []);"),
        );
    }

    /**
     * A `docker` first in the `PATH` that writes its arguments to the file `called`.
     */
    private function fakeDocker(): void
    {
        $bin = $this->project . '/bin';
        mkdir($bin);
        file_put_contents(
            $bin . '/docker',
            "#!/bin/sh\necho \"\$@\" > " . escapeshellarg($this->project . '/called') . "\n",
        );
        chmod($bin . '/docker', 0o755);
        $this->path = (string) getenv('PATH');
        putenv('PATH=' . $bin . ':' . $this->path);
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
}
