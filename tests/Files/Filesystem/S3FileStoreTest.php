<?php

declare(strict_types=1);

namespace Orbel\Tests\Files\Filesystem;

use InvalidArgumentException;
use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\CompositionRoot;
use Orbel\Config\CoreSettings;
use Orbel\Domain\FileId;
use Orbel\Files\Filesystem\S3Bucket;
use Orbel\Files\Filesystem\S3Client;
use Orbel\Files\Filesystem\S3FileStore;
use Orbel\Tests\Http\Client\Service;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class S3FileStoreTest extends TestCase
{
    public function testKeepsTheFilesOfEachBatchApart(): void
    {
        $store = new S3FileStore(Buckets::named('shop-files'));
        [$first, $second] = [new FileId('f1'), new FileId('f2')];
        $store->put('b1', $first, Buckets::file('Paid'));
        $store->put('b2', $second, Buckets::file('Sent'));

        self::assertEquals([[$first], [$second]], [$store->list('b1'), $store->list('b2')]);
    }

    public function testReadsAFile(): void
    {
        $store = new S3FileStore(Buckets::named('shop-files'));
        $store->put('b1', new FileId('f1'), Buckets::file('Paid'));

        self::assertSame(['Paid'], iterator_to_array($store->read('b1', new FileId('f1'))));
    }

    public function testRemovesAFile(): void
    {
        $store = new S3FileStore(Buckets::named('shop-files'));
        $store->put('b1', new FileId('f1'), Buckets::file('Paid'));

        $store->remove('b1', new FileId('f1'));

        self::assertSame([], $store->list('b1'));
    }

    #[DoesNotPerformAssertions]
    public function testAcceptsRightSettings(): void
    {
        new S3FileStore(Buckets::named('shop-files'))->refuseWrongSettings();
    }

    #[TestWith(['NoSuchBucket', 'S3_BUCKET'])]
    #[TestWith(['InvalidAccessKeyId', 'S3_ACCESS_KEY_ID'])]
    #[TestWith(['Unauthorized', 'S3_ACCESS_KEY_ID'])]
    #[TestWith(['SignatureDoesNotMatch', 'S3_SECRET_ACCESS_KEY'])]
    #[TestWith(['AuthorizationHeaderMalformed', 'S3_REGION'])]
    #[TestWith(['PermanentRedirect', 'S3_URL'])]
    #[TestWith(['website', 'S3_URL'])]
    #[TestWith(['AccessDenied', 'the five settings'])]
    public function testNamesTheSettingThatS3Refuses(string $code, string $setting): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($setting);

        new S3FileStore(Buckets::named($code))->refuseWrongSettings();
    }

    public function testStopsTheStartOfTheProject(): void
    {
        $address = Service::address(__DIR__ . '/bucket.php');
        $settings = new CoreSettings([
            'DATABASE_URL' => TestDatabase::unreachable()->address,
            'TRUSTED_PROXIES' => 'none',
            'FILE_STORE' => 's3',
            'S3_URL' => "http://{$address}",
            'S3_REGION' => 'auto',
            'S3_BUCKET' => 'NoSuchBucket',
            'S3_ACCESS_KEY_ID' => 'shop',
            'S3_SECRET_ACCESS_KEY' => 'a+secret/=',
            'ALLOWED_PRIVATE_HOSTS' => $address,
        ]);
        $commands = CompositionRoot::commands($settings, new ProjectFolder(dirname(__DIR__, 2) . '/Witness/files'));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('S3_BUCKET');

        ($commands['serve'] ?? self::fail('No command.'))()->run([], static function (): void {});
    }

    #[TestWith(['s3.eu-west-3.amazonaws.com'], 'without https')]
    #[TestWith(['http://127.0.0.1:9000'], 'a private machine that the project does not name')]
    public function testRefusesAnAddress(string $url): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs(
            'S3_URL is wrong. Write an address with https, such as https://s3.eu-west-3.amazonaws.com. '
            . 'If it is a service of your network, write its machine:port in ALLOWED_PRIVATE_HOSTS (B47).',
        );

        new S3FileStore(new S3Bucket(new S3Client(Buckets::settings($url), [])))->refuseWrongSettings();
    }

    public function testStartsWhileS3IsDown(): void
    {
        $logs = Reader::ofTheLogs();

        new S3FileStore(Buckets::at(Service::closed()))->refuseWrongSettings();

        self::assertStringContainsString('The call to S3 failed', $logs->text());
    }
}
