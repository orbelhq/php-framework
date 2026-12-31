<?php

declare(strict_types=1);

namespace Orbel\Tests\Files\Filesystem;

use Orbel\Files\FileStoreUnavailable;
use Orbel\Files\Filesystem\S3Bucket;
use Orbel\Files\Filesystem\S3Content;
use Orbel\Http\Client\ServiceFailed;
use Orbel\Tests\Observability\Reader;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class S3MultipartUploadTest extends TestCase
{
    private const int BYTES_OF_A_PART = 4_000_000;

    /** @param int<1, max> $size */
    #[TestDox('Sends each byte once and in order, with $_dataName')]
    #[TestWith([self::BYTES_OF_A_PART + 1], 'a last part of one byte')]
    #[TestWith([2 * self::BYTES_OF_A_PART], 'two whole parts')]
    public function testSendsEachByteOnceAndInOrder(int $size): void
    {
        $bucket = Buckets::named('shop-files');
        $content = random_bytes($size);

        self::put($bucket, $content);

        self::assertSame(['b1/f#1'], $bucket->keys('b1/'));
        self::assertTrue(implode('', iterator_to_array($bucket->get('b1/f#1'), preserve_keys: false)) === $content);
        self::assertSame(0, Buckets::parts());
    }

    public function testWaitsWhileS3JoinsTheParts(): void
    {
        $this->expectNotToPerformAssertions();

        self::put(Buckets::named('joins-slowly'), 'Paid');
    }

    /** @param class-string<RuntimeException> $error */
    #[TestWith(['loses-part-2', FileStoreUnavailable::class, 'S3 answered 503 .'])]
    #[TestWith(['forgets-tags', ServiceFailed::class, 'S3 gave no ETag to a part of a file.'])]
    #[TestWith([
        'joins-nothing',
        ServiceFailed::class,
        'S3 did not join the parts of a file. It answered 200 InternalError.',
    ])]
    public function testLeavesNoPartWhenTheUploadFails(string $bucket, string $error, string $sentence): void
    {
        try {
            self::putTwoParts(Buckets::named($bucket));
            self::fail('This bucket works.');
        } catch (RuntimeException $failure) {
            self::assertSame([$error, $sentence], [$failure::class, $failure->getMessage()]);
            self::assertSame(0, Buckets::parts());
        }
    }

    public function testSaysWhyTheUploadFailedAndWritesThatItsPartsStay(): void
    {
        $logs = Reader::ofTheLogs();

        try {
            self::putTwoParts(Buckets::named('keeps-parts'));
            self::fail('This bucket works.');
        } catch (FileStoreUnavailable $failure) {
            self::assertSame('S3 answered 503 .', $failure->getMessage());
            self::assertStringContainsString('S3 answered 500 .', $logs->text());
        }
    }

    public function testRefusesAnAnswerThatStartsNoUpload(): void
    {
        $this->expectExceptionObject(new ServiceFailed('S3 answered something else than the start of an upload.'));

        self::putTwoParts(Buckets::named('website'));
    }

    private static function putTwoParts(S3Bucket $bucket): void
    {
        self::put($bucket, str_repeat('a', self::BYTES_OF_A_PART + 1));
    }

    private static function put(S3Bucket $bucket, string $content): void
    {
        $whole = S3Content::of(Buckets::file($content)->stream);

        $bucket->putParts('b1/f#1', $whole->parts(self::BYTES_OF_A_PART));
    }
}
