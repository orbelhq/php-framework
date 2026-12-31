<?php

declare(strict_types=1);

namespace Orbel\Tests\Files\Filesystem;

use Orbel\Files\FileStoreUnavailable;
use Orbel\Http\Client\ServiceFailed;
use Orbel\Tests\Http\Client\Service;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class S3TransferTest extends TestCase
{
    #[TestWith(['broken-429'])]
    #[TestWith(['broken-500'])]
    #[TestWith(['broken-503'])]
    public function testCanBeTriedLater(string $bucket): void
    {
        $this->expectException(FileStoreUnavailable::class);

        Buckets::named($bucket)->check();
    }

    #[TestWith(['moved'])]
    #[TestWith(['broken-403'])]
    public function testFailsInTheSameWayWhenItIsTriedAgain(string $bucket): void
    {
        $this->expectException(ServiceFailed::class);

        Buckets::named($bucket)->check();
    }

    public function testRefusesAFileThatStopsInTheMiddle(): void
    {
        $this->expectException(FileStoreUnavailable::class);

        iterator_to_array(Buckets::named('cut')->get('b1/f1'));
    }

    public function testRefusesADocumentWithoutEnd(): void
    {
        $this->expectException(ServiceFailed::class);
        $this->expectExceptionMessage('more than 1 MB');

        Buckets::named('long')->check();
    }

    public function testStopsWhenS3AcceptsTheCallThenSaysNothing(): void
    {
        $silent = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($silent);

        $this->expectExceptionObject(new FileStoreUnavailable('S3 moved no byte for 1 seconds.'));

        Buckets::at((string) stream_socket_get_name($silent, remote: false))->check();
    }

    #[DoesNotPerformAssertions]
    public function testIgnoresTheProxyOfTheSystem(): void
    {
        putenv('http_proxy=http://' . Service::closed());

        try {
            Buckets::named('shop-files')->check();
        } finally {
            putenv('http_proxy');
        }
    }

    public function testSaysThatNobodyAnswers(): void
    {
        $this->expectException(FileStoreUnavailable::class);

        Buckets::at(Service::closed())->check();
    }
}
