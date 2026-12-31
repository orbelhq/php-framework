<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Statement;

use Orbel\Persistence\Row;
use Orbel\Persistence\Statement\InvalidCursor;
use Orbel\Persistence\Statement\OrderByClause;
use Orbel\Persistence\Statement\PageCursor;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class PageCursorTest extends TestCase
{
    private const string SQL = 'FROM crates ORDER BY label';

    public function testReadsWhatItWrote(): void
    {
        $order = OrderByClause::in(self::SQL);
        $cursor = PageCursor::at(new Row(['id' => 'c1', 'label' => 'Éclairs?']), $order);

        self::assertEquals($cursor, PageCursor::read($cursor->text(), $order));
    }

    #[TestWith(['%%%'], 'not base64')]
    #[TestWith(['Ym9va3M'], 'not JSON')]
    #[TestWith(['eyJhIjoxfQ'], 'an object')]
    #[TestWith(['WyJsYWJlbCIsIkJvb2tzIl0'], 'two parts')]
    #[TestWith(['WyItbGFiZWwiLCJCb29rcyIsImMxIl0'], 'another order')]
    #[TestWith(['WyJsYWJlbCIsbnVsbCwiYzEiXQ'], 'no value')]
    #[TestWith(['WyJsYWJlbCIsIkJvb2tzIiwxXQ'], 'an identifier that is a number')]
    #[TestWith(['WyJsYWJlbCIsIkJvb2tzIiwiY1x1MDAwMCJd'], 'an identifier that no database takes')]
    public function testRefusesACursorThatItDidNotWrite(string $text): void
    {
        $this->expectExceptionObject(new InvalidCursor());

        PageCursor::read($text, OrderByClause::in(self::SQL));
    }

    public function testFollowsAColumnThatIsTrueOrFalse(): void
    {
        $order = OrderByClause::in('FROM crates ORDER BY is_paid');
        $cursor = PageCursor::at(new Row(['id' => 'c1', 'is_paid' => false]), $order);

        self::assertFalse(PageCursor::read($cursor->text(), $order)->value);
    }
}
