<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence;

use LogicException;
use Orbel\Application\PageRequest;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Statement\InvalidCursor;
use Orbel\Tests\Persistence\Warehouse\CrateStateView;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Throwable;

final class PageReaderTest extends TestCase
{
    private const array OLD_LETTERS = [
        'mysql' => 'ALTER TABLE crates MODIFY label VARCHAR(100) CHARACTER SET ascii NOT NULL',
    ];

    /** @param literal-string $direction */
    #[TestDox('Refuses a page that would lose a line whose column is empty, $direction')]
    #[DataProvider('directions')]
    public function testRefusesAPageThatWouldLoseALine(string $server, string $direction): void
    {
        $base = self::withPrices($server, 7);
        $base->prepare("UPDATE crates SET price_amount = NULL WHERE label = 'crate 0003'");

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('follows price_amount, which can be empty (H5).');

        self::pages($base, new CountedSource($base->connection), "FROM crates ORDER BY price_amount {$direction}");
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
    public function testRefusesALineWhoseColumnIsEmptyOnASinglePage(string $server): void
    {
        $base = self::withPrices($server, 2);
        $base->prepare("UPDATE crates SET price_amount = NULL WHERE label = 'crate 0001'");

        $this->expectException(LogicException::class);

        self::pages($base, new CountedSource($base->connection), 'FROM crates ORDER BY price_amount');
    }

    /** @param literal-string $sql */
    #[TestDox('Asks $questions questions for $lines lines $sql')]
    #[DataProvider('questions')]
    public function testAsksOneMoreQuestionForTheLastPageOnly(int $lines, string $sql, int $questions): void
    {
        $base = self::withPrices('sqlite:', $lines);
        $source = new CountedSource($base->connection);

        self::pages($base, $source, $sql);

        self::assertSame($questions, $source->statements);
    }

    /** @return iterable<string, array{int, string, int}> */
    public static function questions(): iterable
    {
        yield 'three pages' => [7, 'FROM crates ORDER BY price_amount', 4];
        yield 'a single page' => [3, 'FROM crates ORDER BY price_amount', 1];
        yield 'three pages in the usual order' => [7, 'FROM crates', 3];
    }

    #[TestDox('Never blames itself for the cursor $value')]
    #[DataProvider('wrongTimes')]
    public function testBlamesTheCallerForAWrongCursor(string $server, string $value): void
    {
        $base = self::withPrices($server, 1);

        self::assertNotInstanceOf(DatabaseError::class, self::failure($base, 'packed_at', $value));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testBlamesTheCallerForALetterThatTheColumnCannotHold(string $server): void
    {
        $base = self::withPrices($server, 1);
        $base->prepare(self::OLD_LETTERS[$base->connection->engine->name()] ?? 'SELECT 1');

        self::assertNotInstanceOf(DatabaseError::class, self::failure($base, 'label', '📦'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function wrongTimes(): iterable
    {
        foreach (TestDatabase::servers() as $name => [$server]) {
            yield "{$name}, no time" => [$server, 'never'];
            yield "{$name}, a zone too far" => [$server, '2026-12-28 10:00:00+99:00'];
            yield "{$name}, an unknown zone" => [$server, '2026-12-28 10:00:00 Nowhere/City'];
        }
    }

    private static function withPrices(string $server, int $count): TestDatabase
    {
        $base = TestDatabase::withCrates($server);
        Crates::fill($base, 0, $count);

        return $base->prepare('UPDATE crates SET price_amount = 5');
    }

    /** @param literal-string $column */
    private static function failure(TestDatabase $base, string $column, string $value): ?Throwable
    {
        $cursor = base64_encode(json_encode([$column, $value, 'a'], JSON_THROW_ON_ERROR));
        $page = $base->reads()->page(new PageRequest(3, $cursor));

        try {
            $page->of(CrateStateView::class, "FROM crates ORDER BY {$column}");
        } catch (DatabaseError|InvalidCursor $failure) {
            return $failure;
        }

        return null;
    }

    /** @param literal-string $sql */
    private static function pages(TestDatabase $base, CountedSource $source, string $sql): int
    {
        $count = 0;

        for ($cursor = ''; $cursor !== null; ++$count) {
            $page = $base->reads($source)->page(new PageRequest(3, $cursor))->of(CrateStateView::class, $sql);
            $cursor = $page->nextCursor;
        }

        return $count;
    }
}
