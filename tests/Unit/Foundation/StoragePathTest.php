<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Foundation;

use Orbel\Cache\Cache;
use Orbel\Filesystem\Folders;
use Orbel\Foundation\Application;
use Override;
use PHPUnit\Framework\TestCase;

final class StoragePathTest extends TestCase
{
    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-storage-' . bin2hex(random_bytes(4));
        mkdir($this->project);
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->project);
    }

    public function testARelativeStoragePathIsAFolderOfTheProject(): void
    {
        file_put_contents($this->project . '/.env', "STORAGE_PATH=data\n");
        $app = Application::create($this->project);

        $app->container->make(Cache::class)->set('ping', 'pong');

        self::assertNotSame([], Folders::files($this->project . '/data/cache'));
    }

    public function testAProjectNamedFromTheWorkingFolderKeepsItsStorage(): void
    {
        $folder = (string) getcwd();
        chdir(dirname($this->project));

        try {
            Application::create(basename($this->project))->container->make(Cache::class)->set('ping', 'pong');
        } finally {
            chdir($folder);
        }

        self::assertNotSame([], Folders::files($this->project . '/storage/cache'));
    }
}
