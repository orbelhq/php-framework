<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence;

use LogicException;
use Orbel\Application\Page;
use Orbel\Application\PageRequest;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\NotFound;
use Orbel\Persistence\Row;
use Orbel\Persistence\Search;
use Orbel\Persistence\Statement\InvalidCursor;
use Orbel\Tests\Persistence\Warehouse\CrateId;
use Orbel\Tests\Persistence\Warehouse\CrateStateView;
use Orbel\Tests\Persistence\Warehouse\CrateView;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class ReadsTest extends TestCase
{
    private const string ALL = 'FROM crates ORDER BY label';

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testAsksAsManyQuestionsForManyCratesAsForAFew(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $source = new CountedSource($base->connection);
        Crates::fill($base, 0, 10);
        self::assertCount(10, $base->reads($source)->list(CrateView::class, self::ALL));
        self::assertSame(2, $source->statements);

        Crates::fill($base, 10, 1_000);
        $all = $base->reads($source)->list(CrateView::class, self::ALL);

        self::assertCount(1_000, $all);
        self::assertCount(2, $all[999]->boxes ?? []);
        self::assertSame(4, $source->statements);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testShowsEachCrateOnceFromPageToPage(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        Crates::fill($base, 0, 7);
        $labels = [];
        $cursor = '';

        do {
            $page = self::page($base, $cursor);
            array_push($labels, ...array_map(static fn(CrateView $one): string => $one->label->text, $page->items));
            $cursor = $page->nextCursor;
        } while ($cursor !== null);

        $expected = array_map(static fn(int $number): string => "crate 000{$number}", range(6, 0));
        self::assertSame($expected, $labels);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesACursorOfAnotherList(string $server): void
    {
        $this->expectExceptionObject(new InvalidCursor());

        self::page(TestDatabase::withCrates($server), 'WyJvdGhlciIsMSwiYSJd');
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testLeavesAnErrorThatTheCursorDidNotCause(string $server): void
    {
        $this->expectException(DatabaseError::class);

        TestDatabase::withCrates($server)->reads()->page(new PageRequest(3, ''))->of(CrateView::class, 'FROM nowhere');
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testSearchesAsPeopleType(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        Crates::add($base, 'Éclairs au café');
        $sql = 'SELECT id FROM crates WHERE 1 = 1 [AND label_search LIKE ?]';
        $find = static fn(?string $text): int => count($base->reads()->rows($sql, Search::contains($text)));

        self::assertSame([1, 1, 0, 0], [$find('CAFE'), $find(null), $find('thé'), $find('%')]);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testTakesAListOfValues(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        Crates::fill($base, 0, 3);
        $sql = 'SELECT label FROM crates WHERE label IN (?) ORDER BY label';
        $label = static fn(Row $row): string => $row->text('label');
        $find = static fn(string ...$labels): array => array_map($label, $base->reads()->rows($sql, $labels));

        self::assertSame(['crate 0000', 'crate 0002'], $find('crate 0002', 'crate 0000'));
        self::assertSame([], $find());
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testSaysThatACrateIsMissing(string $server): void
    {
        $base = TestDatabase::withCrates($server);

        try {
            $base->reads()->get(CrateView::class, 'FROM crates WHERE id = ?', 'unknown');
            self::fail('This crate exists.');
        } catch (NotFound $refusal) {
            self::assertSame('crate', $refusal->thing);
            self::assertSame('This crate does not exist.', $refusal->getMessage());
        }
    }

    /** The caller did nothing wrong, so this is not a refusal of the domain. */
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testDoesNotBlameTheCallerForAWrongLine(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        Crates::add($base, 'Books');
        $base->prepare("UPDATE crates SET label = ''");

        $this->expectException(UnexpectedValueException::class);

        $base->reads()->list(CrateView::class, self::ALL);
    }

    /** @param literal-string $direction */
    #[TestDox('Shows each crate once when many are equal, $direction')]
    #[DataProvider('directions')]
    public function testShowsEachCrateOnceWhenManyAreEqual(string $server, string $direction): void
    {
        $base = TestDatabase::withCrates($server);
        Crates::fill($base, 0, 8);
        $ids = [];
        $cursor = '';

        do {
            $sql = "FROM crates ORDER BY state {$direction}";
            $page = $base->reads()->page(new PageRequest(3, $cursor))->of(CrateStateView::class, $sql);
            array_push($ids, ...array_map(static fn(CrateStateView $one): string => $one->id->value, $page->items));
            $cursor = $page->nextCursor;
        } while ($cursor !== null);

        $sorted = $ids;
        sort($sorted);
        self::assertCount(8, array_unique($ids));
        self::assertSame($direction === 'ASC' ? $sorted : array_reverse($sorted), $ids);
    }

    /** @return iterable<string, array{string, string}> */
    public static function directions(): iterable
    {
        foreach (TestDatabase::servers() as $name => [$server]) {
            yield "{$name}, up" => [$server, 'ASC'];
            yield "{$name}, down" => [$server, 'DESC'];
        }
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testAcceptsACommentAtTheEndOfAPage(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        Crates::add($base, 'Books');

        $page = $base->reads()->page(new PageRequest(3, ''))->of(CrateView::class, 'FROM crates -- all of them');

        self::assertCount(1, $page->items);
    }

    public function testRefusesAPageThatFollowsAnOptionalField(): void
    {
        $base = TestDatabase::withCrates('sqlite:');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('follows price_amount, which can be empty (H5).');

        $base->reads()->page(new PageRequest(3, ''))->of(CrateView::class, 'FROM crates ORDER BY price_amount');
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testListsTheOldestIdentifiersFirstWithOneQuestion(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        Crates::fill($base, 0, 1_000);
        $source = new CountedSource($base->connection);

        $identifiers = $base->reads($source)->ids(CrateId::class, 'FROM crates WHERE label <> ?', 'crate 0000');

        $values = array_column($identifiers, 'value');
        $sorted = $values;
        sort($sorted);
        self::assertCount(999, $values);
        self::assertSame($sorted, $values);
        self::assertSame(1, $source->statements);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testAddsWholeNumbers(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        Crates::fill($base, 0, 3);

        $rows = $base->reads()->rows('SELECT SUM(version) AS total FROM crates');

        self::assertSame([3], array_map(static fn(Row $row): int => $row->integer('total'), $rows));
    }

    /** @return Page<CrateView> */
    private static function page(TestDatabase $base, string $cursor): Page
    {
        $request = new PageRequest(3, $cursor);

        return $base->reads()->page($request)->of(CrateView::class, 'FROM crates ORDER BY label DESC');
    }
}
