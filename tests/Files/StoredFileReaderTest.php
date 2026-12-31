<?php

declare(strict_types=1);

namespace Orbel\Tests\Files;

use Iterator;
use Orbel\Domain\FileId;
use Orbel\Files\FileStore;
use Orbel\Files\StoredFileReader;
use Orbel\Files\UploadedFile;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class StoredFileReaderTest extends TestCase
{
    public function testSaysAtOnceThatTheFirstPieceIsNotReadable(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $file = UploadedFile::of('bill.txt', 'text/plain', 4);
        $base->files->open(FileId::new()->value, [$file]);
        $base->transaction->run(static fn() => $base->files->follow([], [$file->id->value]));
        $content = self::createStub(Iterator::class);
        $content->method('rewind')->willThrowException(new RuntimeException('The disk stopped.'));
        $broken = self::createStub(FileStore::class);
        $broken->method('read')->willReturn($content);

        $this->expectExceptionObject(new RuntimeException('The disk stopped.'));

        new StoredFileReader($base->readSide, $broken)->read($file->id);
    }
}
