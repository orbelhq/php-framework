<?php

declare(strict_types=1);

namespace Orbel\Tests\Contracts;

use Orbel\Session\DatabaseSessions;
use Orbel\Session\Sessions;
use Override;

/**
 * The sessions in the database, the same on each engine.
 */
abstract class SessionsContract extends SqlTestCase
{
    private DatabaseSessions $store;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->database->runScript(
            'CREATE TABLE sessions (id VARCHAR(64) PRIMARY KEY, content TEXT NOT NULL, expires_at BIGINT NOT NULL)',
        );
        $this->store = new DatabaseSessions($this->database);
    }

    public function testASessionOpensThenEndsWithThoseOfItsAccount(): void
    {
        $sessions = new Sessions($this->store);
        $session = $sessions->start('7', ['name' => 'Zoé', 'level' => 1.5]);

        self::assertEquals($session, $sessions->find($session->token));
        $sessions->endAll('7');
        $sessions->endAll('7');
        self::assertNull($sessions->find($session->token));
    }

    public function testAValueIsReplacedThenDeletedOnce(): void
    {
        $this->store->set('a', ['one' => 1], 60);
        $this->store->set('a', [2], 60);

        self::assertSame([[2], null], [$this->store->get('a'), $this->store->get('b')]);
        self::assertSame([true, false], [$this->store->delete('a'), $this->store->delete('a')]);
    }

    public function testAnExpiredSessionOpensNothingAndItsRowLeavesAlone(): void
    {
        $this->store->set('old', [1], 0);
        $this->store->set('new', [2], 60);

        self::assertSame([null, [2]], [$this->store->get('old'), $this->store->get('new')]);
        $this->store->deleteExpired();
        self::assertSame([false, true], [$this->store->delete('old'), $this->store->delete('new')]);
    }
}
