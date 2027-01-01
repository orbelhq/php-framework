<?php

declare(strict_types=1);

namespace Orbel\Tests\Files;

use LogicException;
use Orbel\Files\File;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class FileTest extends TestCase
{
    #[TestWith(['image/png', 'image/png', true], 'the announced type')]
    #[TestWith(['image/png', 'application/pdf', false], 'another content')]
    #[TestWith(['image/gif', 'image/gif', false], 'a type that the field does not name')]
    #[TestWith(['text/csv', 'text/plain', true], 'a text whose first bytes say nothing more')]
    #[TestWith(['text/csv', 'text/html', false], 'a page that says CSV')]
    #[TestWith(['text/csv', 'text/x-c', true], 'a text that looks like code')]
    #[TestWith(['text/csv', 'application/json', true], 'a text that holds JSON')]
    #[TestWith(['audio/wav', 'audio/x-wav', true], 'an old name of the same format')]
    #[TestWith(['application/xml', 'text/xml', true], 'another family of the same format')]
    #[TestWith(['text/csv', 'text/xml', false], 'an XML document that says CSV')]
    #[TestWith(['image/png', 'text/plain', false], 'a text that says PNG')]
    #[TestWith(['', 'image/png', false], 'no type')]
    public function testComparesTheTypeWithTheFirstBytes(string $announced, string $found, bool $isAccepted): void
    {
        $file = new File(['image/png', 'text/csv', 'audio/wav', 'application/xml']);

        self::assertSame($isAccepted, $file->accepts($announced, $found));
    }

    public function testAcceptsTenMegabytesUnlessItsFieldSaysAnotherSize(): void
    {
        self::assertSame(
            [10_485_760, 52_428_800],
            [new File(['image/png'])->maxBytes, new File(['image/png'], maxMegabytes: 50)->maxBytes],
        );
    }

    /** @param non-empty-list<string> $types */
    #[TestWith([['image/PNG'], 5], 'a type in capitals')]
    #[TestWith([['image/*'], 5], 'a family of types')]
    #[TestWith([['png'], 5], 'an extension')]
    #[TestWith([['image/png'], 0], 'no byte')]
    #[TestWith([['image/png'], 51], 'more than a body can have')]
    public function testRefusesAWrongMark(array $types, int $maxMegabytes): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('(B7)');

        new File($types, $maxMegabytes);
    }
}
