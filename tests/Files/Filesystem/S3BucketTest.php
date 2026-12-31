<?php

declare(strict_types=1);

namespace Orbel\Tests\Files\Filesystem;

use Closure;
use Orbel\Files\FileStoreUnavailable;
use Orbel\Files\Filesystem\S3Bucket;
use Orbel\Http\Client\ServiceFailed;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class S3BucketTest extends TestCase
{
    public function testGivesBackWhatItReceived(): void
    {
        $bucket = Buckets::named('shop-files');
        $content = random_bytes(300_000);

        $bucket->put('b1/f1', Buckets::file($content)->stream);

        self::assertTrue(implode('', iterator_to_array($bucket->get('b1/f1'), preserve_keys: false)) === $content);
    }

    public function testGivesALargeFileInPieces(): void
    {
        $bucket = Buckets::named('shop-files');
        $bucket->put('b1/f1', Buckets::file(str_repeat('a', 3_000_000))->stream);

        $sizes = array_map(strlen(...), iterator_to_array($bucket->get('b1/f1'), preserve_keys: false));

        self::assertSame(3_000_000, array_sum($sizes));
        self::assertTrue(array_all($sizes, static fn(int $size): bool => $size < 1_000_000));
    }

    public function testListsEveryPageOfOnePrefix(): void
    {
        $bucket = Buckets::named('shop-files');
        self::fill($bucket, ['b1/f1', 'b1/f2', 'b1/f3', 'b1/f4', 'b1/f5', 'b2/f6']);

        self::assertSame(['b1/f1', 'b1/f2', 'b1/f3', 'b1/f4', 'b1/f5'], $bucket->keys('b1/'));
    }

    #[TestWith(['b1/f#1?a=b'])]
    #[TestWith(['..\\other\\f1'])]
    public function testKeepsEverySignOfAKey(string $key): void
    {
        $bucket = Buckets::named('shop-files');

        $bucket->put($key, Buckets::file('Paid')->stream);

        self::assertSame([$key], $bucket->keys(''));
        self::assertSame(['Paid'], iterator_to_array($bucket->get($key)));
    }

    public function testNeverAsksForTheSamePageTwice(): void
    {
        $this->expectExceptionObject(new ServiceFailed('S3 gave the same page of its files again.'));

        Buckets::named('endless')->keys('b1/');
    }

    public function testRefusesAnAnswerThatIsNotAList(): void
    {
        $this->expectExceptionObject(new ServiceFailed('S3 answered something else than its files.'));

        Buckets::named('website')->keys('b1/');
    }

    /** @param Closure(S3Bucket): void $call */
    #[DataProvider('writes')]
    public function testRefusesAPageInPlaceOfAWrite(Closure $call): void
    {
        $this->expectExceptionObject(new ServiceFailed('S3 answered a page where it says nothing.'));

        $call(Buckets::named('website'));
    }

    /** @return iterable<string, array{Closure(S3Bucket): void}> */
    public static function writes(): iterable
    {
        yield 'a new file' => [static fn(S3Bucket $bucket) => $bucket->put('b1/f1', Buckets::file('Paid')->stream)];
        yield 'a file to erase' => [static fn(S3Bucket $bucket) => $bucket->delete('b1/f1')];
    }

    public function testDeletesOneFile(): void
    {
        $bucket = Buckets::named('shop-files');
        self::fill($bucket, ['b1/f1', 'b1/f2']);

        $bucket->delete('b1/f1');

        self::assertSame(['b1/f2'], $bucket->keys('b1/'));
    }

    #[DoesNotPerformAssertions]
    public function testDeletesTwice(): void
    {
        Buckets::named('shop-files')->delete('b1/f1');
    }

    public function testSaysAtOnceThatAFileIsMissing(): void
    {
        $this->expectExceptionObject(new ServiceFailed('S3 answered 404 NoSuchKey.'));

        Buckets::named('shop-files')->get('b1/f1');
    }

    public function testCannotReachAMachineWithoutAnAddress(): void
    {
        $this->expectException(FileStoreUnavailable::class);

        Buckets::at('nowhere.invalid:80')->check();
    }

    /** @param list<string> $keys */
    private static function fill(S3Bucket $bucket, array $keys): void
    {
        array_walk($keys, static fn(string $key) => $bucket->put($key, Buckets::file($key)->stream));
    }
}
