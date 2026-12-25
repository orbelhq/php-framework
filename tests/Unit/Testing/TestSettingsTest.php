<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Testing;

use InvalidArgumentException;
use Orbel\Config\Env;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use Orbel\Tests\Fixtures\ShopTestCase;
use Override;

final class TestSettingsTest extends ShopTestCase
{
    private ?string $project = null;

    #[Override]
    protected function folder(): string
    {
        return $this->project ?? parent::folder();
    }

    #[Override]
    protected function tearDown(): void
    {
        parent::tearDown();

        if ($this->project !== null) {
            Folders::remove($this->project);
        }
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function settings(): array
    {
        return ['DATABASE_READ_URL' => 'postgres://replica/shop'] + parent::settings();
    }

    public function testATestNeverReadsTheReplicaOfTheProject(): void
    {
        self::assertSame('', $this->service(Env::class)->get('DATABASE_READ_URL'));
    }

    public function testATestKeepsItsFilesInAFolderOfItsOwn(): void
    {
        $env = $this->service(Env::class);
        $folder = dirname($env->get('CACHE_PATH'));

        self::assertStringStartsWith(sys_get_temp_dir() . '/orbel-test-', $folder);
        self::assertSame($folder . '/cache', $env->get('CACHE_PATH'));
        self::assertSame($folder . '/uploads', $env->get('UPLOAD_PATH'));
        self::assertSame('testing', $env->get('APP_ENV'));
    }

    public function testTheServerOfTheTestsIsTheOneOfTheEnvFile(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-project-' . bin2hex(random_bytes(6));
        Folders::create($this->project, Folders::PRIVATE_FOLDER);
        Files::write($this->project . '/.env', 'DATABASE_URL=oracle://localhost/shop');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('DATABASE_URL must be');

        $this->app();
    }
}
