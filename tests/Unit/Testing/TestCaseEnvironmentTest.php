<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Testing;

use Orbel\Config\Env;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use Orbel\Testing\TestCase;
use Orbel\Tests\Fixtures\ProjectFile;
use Override;

/**
 * A project that adds a variable to the environment of its tests, over the one of its `.env`, and cannot move its
 * storage out of the temporary folder.
 */
final class TestCaseEnvironmentTest extends TestCase
{
    private static string $project;

    #[Override]
    public static function setUpBeforeClass(): void
    {
        self::$project = sys_get_temp_dir() . '/orbel-environment-' . bin2hex(random_bytes(4));
        Folders::create(self::$project . '/routes', 0o700);
        Files::write(self::$project . '/routes/v1.php', ProjectFile::routes());
        Files::write(self::$project . '/.env', "MAIL_DSN=smtp://mail.example.com\nAPP_ENV=production\n");
    }

    #[Override]
    public static function tearDownAfterClass(): void
    {
        Folders::remove(self::$project);
    }

    public function testAVariableOfTheProjectIsAddedToThoseOfTheTests(): void
    {
        $env = $this->app()->container->make(Env::class);

        self::assertSame(['null://', 'testing'], [$env->get('MAIL_DSN'), $env->get('APP_ENV')]);
        self::assertSame('json', $env->get('STORAGE_DRIVER'));
    }

    #[Override]
    protected function environment(): array
    {
        return ['MAIL_DSN' => 'null://', 'STORAGE_DRIVER' => 'database'] + parent::environment();
    }

    #[Override]
    protected function basePath(): string
    {
        return self::$project;
    }
}
