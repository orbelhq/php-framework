<?php

declare(strict_types=1);

namespace Orbel\Tests\Files\Filesystem;

use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\CompositionRoot;
use Orbel\Config\CoreSettings;
use Orbel\Files\Filesystem\S3BackupStore;
use Orbel\Http\Client\ServiceFailed;
use Orbel\Tests\Http\Client\Service;
use Orbel\Tests\NewProject;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class S3BackupStoreTest extends TestCase
{
    public function testGivesBackTheCopyThatItReceived(): void
    {
        $store = new S3BackupStore(Buckets::named('shop-files'));
        $copy = sys_get_temp_dir() . '/app-' . bin2hex(random_bytes(6)) . '.db';
        file_put_contents($copy, 'the database');

        $store->put($copy);

        self::assertSame([basename($copy)], $store->names());
        self::assertSame(['the database'], iterator_to_array($store->read(basename($copy))));
    }

    #[TestWith([12, 'S3 answered 403 forgets-tags.'], 'as large as a part')]
    #[TestWith([11, 'S3 gave no ETag to a part of a file.'], 'larger than a part')]
    public function testSendsOnlyALargeCopyInParts(int $bytesOfAPart, string $refusal): void
    {
        $copy = (string) tempnam(sys_get_temp_dir(), 'app-');
        file_put_contents($copy, 'the database');

        $this->expectExceptionObject(new ServiceFailed($refusal));

        new S3BackupStore(Buckets::named('forgets-tags'), $bytesOfAPart)->put($copy);
    }

    public function testSaysThatACopyDisappeared(): void
    {
        set_error_handler(static fn(): bool => true, E_WARNING);
        $this->expectExceptionObject(new RuntimeException('/nowhere/app.db cannot be read.'));

        try {
            new S3BackupStore(Buckets::named('shop-files'))->put('/nowhere/app.db');
        } finally {
            restore_error_handler();
        }
    }

    public function testReceivesTheBackupsOfAProjectThatAsksForIt(): void
    {
        $bucket = Buckets::named('shop-files');
        $address = Service::address(__DIR__ . '/bucket.php');
        $settings = new CoreSettings([
            'DATABASE_URL' => TestDatabase::withCrates('sqlite:')->address,
            'TRUSTED_PROXIES' => 'none',
            'BACKUP_STORE' => 's3',
            'S3_URL' => "http://{$address}",
            'S3_REGION' => 'auto',
            'S3_BUCKET' => 'shop-files',
            'S3_ACCESS_KEY_ID' => 'shop',
            'S3_SECRET_ACCESS_KEY' => 'a+secret/=',
            'ALLOWED_PRIVATE_HOSTS' => $address,
        ]);
        $commands = CompositionRoot::commands($settings, new ProjectFolder(NewProject::empty()));

        ($commands['backup'] ?? self::fail('No command.'))()->run([], static function (): void {});

        self::assertCount(1, new S3BackupStore($bucket)->names());
    }
}
