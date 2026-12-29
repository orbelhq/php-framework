<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence;

use Orbel\Persistence\Search;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SearchTest extends TestCase
{
    #[TestWith(['  Éclairs,  au CAFÉ! ', 'eclairs au cafe'], 'accents, capitals and signs')]
    #[TestWith(['Œuvre', 'oeuvre'], 'two letters in one')]
    #[TestWith(['Ǿre', 'ore'], 'a letter with a line and an accent')]
    #[TestWith(['Straße 12', 'strasse 12'], 'a letter of German')]
    #[TestWith(['100%_done', '100 done'], 'the signs of LIKE')]
    public function testKeepsWhatPeopleType(string $text, string $plain): void
    {
        self::assertSame($plain, Search::plain($text));
    }

    public function testKeepsThe255FirstCharacters(): void
    {
        self::assertSame(str_repeat('e', 255), Search::plain(str_repeat('é', 256)));
    }

    public function testCutsALongTextWithoutASpaceAtItsEnd(): void
    {
        self::assertSame(str_repeat('a', 254), Search::plain(str_repeat('a', 254) . ' b'));
    }
}
