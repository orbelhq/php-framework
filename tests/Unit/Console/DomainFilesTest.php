<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\DomainFiles;
use Orbel\Filesystem\Folders;
use Override;
use PHPUnit\Framework\TestCase;

final class DomainFilesTest extends TestCase
{
    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-domain-' . bin2hex(random_bytes(4));
        mkdir($this->project);
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->project);
    }

    public function testAModuleThatTheMapListsLeavesItAsItIs(): void
    {
        $map = "parameters:\n    orbel:\n        modules:\n            App\\Lamps: []\n";
        file_put_contents($this->project . '/phpstan.neon.dist', $map);

        $files = new DomainFiles($this->project, ['store'])->write('Lamp', ['name' => 'required|string'], '/lamps', 1);

        self::assertSame(['tests/Feature/LampsTest.php', 'routes/api.php'], array_slice($files, -2));
        self::assertStringEqualsFile($this->project . '/phpstan.neon.dist', $map);
    }
}
