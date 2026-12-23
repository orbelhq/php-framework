<?php

declare(strict_types=1);

namespace Orbel\Tests\Contracts;

use Orbel\Data\PageRequest;
use Orbel\Data\Table;
use Orbel\Data\Tables;
use Orbel\Domain\NotFoundException;
use Orbel\Domain\TakenException;
use Override;

/**
 * What a table does with an id that is a text.
 */
abstract class TextIdContract extends SqlTestCase
{
    private const string FIRST = '0197f0a0-0000-7000-8000-000000000001';

    private const string SECOND = '0197f0a0-0000-7000-8000-000000000002';

    /** The type of a UUID, by driver. */
    private const array UUID = ['mysql' => 'CHAR(36)', 'pgsql' => 'UUID', 'sqlite' => 'TEXT'];

    /** @var Table<Ticket> */
    protected Table $tickets;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->database->runScript(sprintf(
            'CREATE TABLE tickets (id %s NOT NULL PRIMARY KEY, code VARCHAR(20) NOT NULL UNIQUE, '
            . 'version INTEGER NOT NULL DEFAULT 1)',
            self::UUID[$this->database->driver()] ?? '',
        ));
        $this->tickets = new Tables($this->database)->of(Ticket::class);
    }

    public function testTheIdOfTheDomainIsStored(): void
    {
        $ticket = $this->tickets->create(['id' => self::SECOND, 'code' => 'B']);

        self::assertSame([self::SECOND, 'B', 1], [$ticket->id, $ticket->code, $ticket->version]);
        self::assertEquals($ticket, $this->tickets->find(self::SECOND));
        self::assertEquals($ticket, $this->tickets->first(['id' => self::SECOND]));
    }

    public function testAnIdThatIsThereIsTaken(): void
    {
        $this->createTickets();

        $this->expectExceptionObject(new TakenException('id'));
        $this->tickets->create(['id' => self::FIRST, 'code' => 'C']);
    }

    public function testTheRowOfATextIdIsChangedAlone(): void
    {
        $this->createTickets();
        $changed = $this->tickets->update(self::FIRST, ['id' => self::SECOND, 'code' => 'A', 'version' => 2]);
        $next = static fn(Ticket $ticket): array => ['version' => $ticket->version + 1];

        self::assertSame([self::FIRST, 2], [$changed->id, $changed->version]);
        self::assertSame(3, $this->tickets->change(self::FIRST, $next)->version);
        self::assertSame(1, $this->tickets->find(self::SECOND)->version);
        $this->expectExceptionObject(new TakenException('code'));
        $this->tickets->update(self::FIRST, ['code' => 'B']);
    }

    public function testTheRowOfATextIdIsDeletedAlone(): void
    {
        $this->createTickets();
        $this->tickets->delete(self::FIRST);

        self::assertSame([self::SECOND], array_keys($this->tickets->findMany([self::FIRST, self::SECOND])));
        $this->expectExceptionObject(
            new NotFoundException(sprintf('Nothing in tickets has the id %s.', self::FIRST)),
        );
        $this->tickets->delete(self::FIRST);
    }

    public function testManyTicketsAreReadByTheirIdAndPagedInItsOrder(): void
    {
        $this->createTickets();
        $many = $this->tickets->findMany([self::SECOND, self::FIRST]);
        $rows = $this->tickets->paginate(new PageRequest())->rows;

        self::assertSame(['B', 'A'], [$many[self::SECOND]->code, $many[self::FIRST]->code]);
        self::assertSame(
            [self::FIRST, self::SECOND],
            array_map(static fn(Ticket $ticket): string => $ticket->id, $rows),
        );
    }

    public function testANumberIsTheIdOfNoTicket(): void
    {
        $this->createTickets();

        self::assertSame([], $this->tickets->findMany([197]));
        $this->expectExceptionObject(new NotFoundException('Nothing in tickets has the id 197.'));
        $this->tickets->find(197);
    }

    protected function createTickets(): void
    {
        $this->tickets->create(['id' => self::SECOND, 'code' => 'B']);
        $this->tickets->create(['id' => self::FIRST, 'code' => 'A']);
    }
}
