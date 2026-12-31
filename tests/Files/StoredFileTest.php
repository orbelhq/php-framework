<?php

declare(strict_types=1);

namespace Orbel\Tests\Files;

use ArrayIterator;
use Generator;
use Orbel\Files\StoredFile;
use Orbel\Tests\Observability\Reader;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class StoredFileTest extends TestCase
{
    public function testGivesEachPiece(): void
    {
        $logs = Reader::ofTheLogs();
        $file = new StoredFile('bill.txt', 'text/plain', 6, new ArrayIterator(['Pa', 'id', '!!']));

        self::assertSame(['Pa', 'id', '!!'], iterator_to_array($file->pieces(), preserve_keys: false));
        self::assertSame('', $logs->text());
    }

    public function testSaysInTheLogsThatAFileIsShorter(): void
    {
        $logs = Reader::ofTheLogs();

        iterator_to_array(new StoredFile('bill.txt', 'text/plain', 6, new ArrayIterator(['Paid']))->pieces());

        self::assertStringContainsString('A stored file holds 4 bytes, and 6 were kept.', $logs->text());
    }

    public function testStopsWhenTheStoreStopsInTheMiddle(): void
    {
        $logs = Reader::ofTheLogs();
        $file = new StoredFile('bill.txt', 'text/plain', 6, self::stopping());

        self::assertSame(['Paid'], iterator_to_array($file->pieces(), preserve_keys: false));
        self::assertSame(1, substr_count($logs->text(), '"event.name":"exception"'));
    }

    /** @return Generator<string> */
    private static function stopping(): Generator
    {
        yield 'Paid';

        throw new RuntimeException('The disk stopped.');
    }
}
