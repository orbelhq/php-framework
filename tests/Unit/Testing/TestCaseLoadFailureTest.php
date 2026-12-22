<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Testing;

use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use Orbel\Testing\TestCase;
use Override;
use RuntimeException;

/**
 * A project whose bootstrap fails: the environment of the process is back all the same.
 */
final class TestCaseLoadFailureTest extends TestCase
{
    private static string $project;

    #[Override]
    public static function setUpBeforeClass(): void
    {
        self::$project = sys_get_temp_dir() . '/orbel-failure-' . bin2hex(random_bytes(4));
        Folders::create(self::$project . '/bootstrap', 0o700);
        Files::write(self::$project . '/bootstrap/app.php', "<?php\n\nreturn 'no application';\n");
    }

    #[Override]
    public static function tearDownAfterClass(): void
    {
        Folders::remove(self::$project);
    }

    public function testTheEnvironmentIsBackWhenTheLoadFails(): void
    {
        try {
            $this->app();
            self::fail('A bootstrap that returns no application should be refused.');
        } catch (RuntimeException) {
            self::assertFalse(getenv('STORAGE_PATH'));
            self::assertFalse(getenv('STORAGE_DRIVER'));
        }
    }

    #[Override]
    protected function basePath(): string
    {
        return self::$project;
    }
}
