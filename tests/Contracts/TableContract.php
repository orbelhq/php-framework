<?php

declare(strict_types=1);

namespace Orbel\Tests\Contracts;

use Closure;
use DateTimeImmutable;
use LogicException;
use Orbel\Data\PageRequest;
use Orbel\Data\Table;
use Orbel\Data\Tables;
use Orbel\Domain\NotFoundException;
use Orbel\Domain\RefusedException;
use Orbel\Domain\TakenException;
use Orbel\Validation\ValidationException;
use Override;
use PDOException;
use Throwable;

/**
 * What a table does, on each engine.
 */
abstract class TableContract extends SqlTestCase
{
    /** @var Table<Note> */
    protected Table $notes;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->database->runScript(<<<SQL
            CREATE TABLE notes (
                id {$this->id()},
                title VARCHAR(20) NOT NULL DEFAULT 'untitled' UNIQUE,
                pinned BOOLEAN NOT NULL DEFAULT FALSE,
                weight NUMERIC(6, 2),
                level INTEGER,
                words TEXT,
                read_at TIMESTAMP NULL,
                {$this->database->identifier('order')} INTEGER
            )
            SQL);
        $this->createLinks();
        $this->notes = new Tables($this->database)->of(Note::class);
    }

    private function createLinks(): void
    {
        $this->database->runScript(<<<SQL
            CREATE TABLE note_links (
                id {$this->id()},
                note_id INTEGER NOT NULL,
                FOREIGN KEY (note_id) REFERENCES notes (id)
            )
            SQL);
    }

    public function testAModelComesBackWithTheTypesOfItsFields(): void
    {
        $created = $this->notes->create([
            'title' => 'Read',
            'pinned' => true,
            'weight' => 12.5,
            'level' => NoteLevel::High,
            'words' => ['a', 'é'],
            'read_at' => new DateTimeImmutable('2026-12-18T12:00:00+02:00'),
        ]);

        self::assertEquals($created, $this->notes->find(1));
        self::assertSame(
            [1, 'Read', true, 12.5, NoteLevel::High, ['a', 'é']],
            [$created->id, $created->title, $created->pinned, $created->weight, $created->level, $created->words],
        );
        self::assertEquals(new DateTimeImmutable('2026-12-18T10:00:00Z'), $created->read_at);
    }

    public function testTheTableSetsTheFieldsThatAreNotGiven(): void
    {
        $bare = $this->notes->create([]);
        $note = $this->notes->create(['title' => 'Named', 'id' => 9]);

        self::assertSame(
            [1, 'untitled', false, null, null],
            [$bare->id, $bare->title, $bare->pinned, $bare->weight, $bare->words],
        );
        self::assertSame([2, 'Named'], [$note->id, $note->title]);
    }

    public function testAPageIsFilteredSortedAndCounted(): void
    {
        $this->createNotes();
        $page = $this->notes->paginate(new PageRequest(2, 2), ['pinned' => true, 'sort' => '-title', 'weight' => null]);

        self::assertSame(['a'], self::titles($page->rows));
        self::assertSame(3, $page->total);
        self::assertSame(['e', 'd'], self::titles($this->notes->paginate(new PageRequest(1, 2), [
            'sort' => '-title',
        ])->rows));
    }

    public function testRowsOfTheSameValueFollowTheirId(): void
    {
        $this->createNotes();

        self::assertSame(
            ['b', 'd', 'c', 'a', 'e'],
            self::titles($this->notes->paginate(new PageRequest(), ['sort' => 'pinned'])->rows),
        );
        self::assertSame(
            ['c', 'b', 'a', 'd', 'e'],
            self::titles($this->notes->paginate(new PageRequest())->rows),
        );
    }

    public function testAnOrderByNoColumnIsAMistakeOfTheClient(): void
    {
        foreach (['id; DROP TABLE notes', '-none', ''] as $sort) {
            try {
                $this->notes->paginate(new PageRequest(), ['sort' => $sort]);
                self::fail(sprintf('An order by "%s" should be refused.', $sort));
            } catch (ValidationException $error) {
                self::assertSame(['sort' => ['The sort field names no field of the list.']], $error->errors);
            }
        }
    }

    public function testAColumnThatTheModelLeavesOutStillOrders(): void
    {
        $this->database->runScript('ALTER TABLE notes ADD COLUMN place INTEGER');
        $this->createNotes();

        self::assertCount(5, $this->notes->paginate(new PageRequest(), ['sort' => '-place'])->rows);
    }

    public function testAWrongFilterStaysAFaultOfTheCode(): void
    {
        $this->expectException(PDOException::class);

        $this->notes->paginate(new PageRequest(), ['none' => 1]);
    }

    public function testATableThatIsMissingIsNotAMistakeOfTheClient(): void
    {
        $this->database->runScript('DROP TABLE note_links; DROP TABLE notes');
        $this->expectException(PDOException::class);

        $this->notes->paginate(new PageRequest(), ['sort' => 'none']);
    }

    public function testTheFirstRowIsTheOneOfTheValuesOrNull(): void
    {
        $this->createNotes();
        $this->notes->update(1, ['weight' => 2]);

        self::assertSame('b', $this->notes->first(['pinned' => false])?->title);
        self::assertSame('b', $this->notes->first(['weight' => null])?->title);
        self::assertNull($this->notes->first(['title' => 'z']));
    }

    public function testManyRowsAreReadByTheirId(): void
    {
        $this->createNotes();

        self::assertSame([1 => 'c', 3 => 'a'], self::titles($this->notes->findMany([3, 1, 99])));
        self::assertSame([], $this->notes->findMany([]));
    }

    public function testAnUnknownIdIsNotFound(): void
    {
        $missing = new NotFoundException('Nothing in notes has the id 9.');
        $calls = [
            fn(int $id): Note => $this->notes->find($id),
            fn(int $id): Note => $this->notes->update($id, ['title' => 'x']),
            fn(int $id): null => $this->notes->delete($id),
        ];

        foreach ($calls as $call) {
            self::assertRefused($missing, static fn(): mixed => $call(9));
        }

        self::assertSame([], $this->notes->findMany([9_999_999_999]));
    }

    public function testAnUpdateChangesTheFieldsGivenAndNeverTheId(): void
    {
        $this->createNotes();
        $changed = $this->notes->update(1, ['id' => 7, 'title' => 'z', 'level' => 1, 'order' => 3]);

        self::assertSame([1, 'z', true, NoteLevel::Low, 3], [
            $changed->id, $changed->title, $changed->pinned, $changed->level, $changed->order,
        ]);
        self::assertEquals($changed, $this->notes->update(1, []));
    }

    public function testACheckReadsTheStoredRowAndMayRefuseTheWrite(): void
    {
        $this->createNotes();
        $check = static fn(Note $note): null => $note->pinned ? throw new RefusedException('It is pinned.') : null;
        $refused = new RefusedException('It is pinned.');

        self::assertRefused($refused, fn(): Note => $this->notes->update(1, ['title' => 'x'], $check));
        self::assertRefused($refused, fn(): Note => $this->notes->change(1, self::doubled(...), $check));
        self::assertRefused($refused, fn(): null => $this->notes->delete(1, $check));
        self::assertSame('c', $this->notes->find(1)->title);
        $this->notes->delete(2, $check);
        self::assertNull($this->notes->first(['id' => 2]));
    }

    public function testARuleOfTheModelGivesTheFieldsToChange(): void
    {
        $this->createNotes();

        self::assertSame('cc', $this->notes->change(1, self::doubled(...))->title);
    }

    public function testAValueThatAnotherRowHasIsTaken(): void
    {
        $this->createNotes();

        self::assertRefused(new TakenException('title'), fn(): Note => $this->notes->create(['title' => 'a']));
        self::assertRefused(new TakenException('title'), fn(): Note => $this->notes->update(1, ['title' => 'a']));
        self::assertSame('c', $this->notes->update(1, ['title' => 'c'])->title);
    }

    public function testARowThatAnotherOneNamesIsKept(): void
    {
        $this->createNotes();
        $links = new Tables($this->database)->of(NoteLink::class);
        $links->create(['note_id' => 1]);
        $linked = new RefusedException(
            'Another row depends on this one, or the row that it names does not exist.',
        );

        self::assertRefused($linked, fn(): null => $this->notes->delete(1));
        self::assertRefused($linked, static fn(): NoteLink => $links->create(['note_id' => 99]));
        self::assertSame('c', $this->notes->find(1)->title);
    }

    public function testWritesOfOneTransactionAreKeptTogether(): void
    {
        $stop = new LogicException('stop');

        self::assertRefused($stop, fn(): mixed => $this->database->transaction(function () use ($stop): never {
            $this->notes->create(['title' => 'a']);

            throw $stop;
        }));
        self::assertSame(0, $this->notes->paginate(new PageRequest())->total);
    }

    /**
     * Asserts that the work throws an error of this class and message.
     *
     * @param Closure(): mixed $work
     */
    protected static function assertRefused(Throwable $expected, Closure $work): void
    {
        try {
            $work();
        } catch (Throwable $error) {
            self::assertSame([$expected::class, $expected->getMessage()], [$error::class, $error->getMessage()]);

            return;
        }

        self::fail(sprintf('A %s was expected.', $expected::class));
    }

    /**
     * Five notes, those with an odd number pinned.
     */
    private function createNotes(): void
    {
        foreach (['c', 'b', 'a', 'd', 'e'] as $index => $title) {
            $this->notes->create(['title' => $title, 'pinned' => $index % 2 === 0]);
        }
    }

    /**
     * @param array<int, Note> $notes
     *
     * @return array<int, string>
     */
    private static function titles(array $notes): array
    {
        return array_map(static fn(Note $note): string => $note->title, $notes);
    }

    /**
     * @return array<string, mixed>
     */
    private static function doubled(Note $note): array
    {
        return ['title' => $note->title . $note->title];
    }
}
