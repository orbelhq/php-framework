<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\Session;

use Closure;
use Orbel\Application\Caller;
use Orbel\Application\PageRequest;
use Orbel\Persistence\Isolation;
use Orbel\Persistence\Mapping\Mappings;
use Orbel\Persistence\Reads;
use Orbel\Persistence\Row;
use Orbel\Persistence\Statement\Statement;
use Orbel\Security\AccountParts;
use Orbel\Security\CallerCheck;
use Orbel\Security\NewSession;
use Orbel\Security\Session\BearerToken;
use Orbel\Security\Session\ChosenSessionStore;
use Orbel\Security\Session\ListSessions;
use Orbel\Security\Session\ListSessionsInput;
use Orbel\Security\Session\OpenAccess;
use Orbel\Security\Session\RedisSessions;
use Orbel\Security\Session\Session;
use Orbel\Security\Session\SessionOpener;
use Orbel\Security\Session\SessionRevocations;
use Orbel\Security\Session\SessionStore;
use Orbel\Security\Session\SessionView;
use Orbel\Security\Session\SqlSessionList;
use Orbel\Security\Session\SqlSessions;
use Orbel\Security\Sessions;
use Orbel\Security\SessionStart;
use Orbel\Security\SignIn\MfaEnrollments;
use Orbel\Security\SignIn\NewPasswords;
use Orbel\Security\SignIn\Proof;
use Orbel\Security\UserProvider;
use Orbel\Tests\Clock\MovingClock;
use Orbel\Tests\Persistence\CountedSource;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Redis\TestRedis;
use RuntimeException;

/** Two days for a session, and three sessions for each user. */
final readonly class SessionCounter
{
    public Sessions $sessions;

    private CallerCheck $callers;

    private function __construct(
        private TestDatabase $database,
        public MovingClock $clock,
        public SessionStore $stored,
        ChosenSessionStore $store,
        ?UserProvider $users = null,
    ) {
        $revocations = new SessionRevocations($database->transaction, $clock);
        $enrollments = new MfaEnrollments($database->transaction);
        $access = new OpenAccess($database->transaction, $stored, $revocations, null, new AccountParts());
        $passwords = $users === null ? null : new NewPasswords($users, $access);
        $opener = new SessionOpener($database->transaction, $stored, $revocations, $store, $enrollments, 2, $passwords);
        $this->sessions = new Sessions($opener, $access, null, 'SignIn');
        $this->callers = new CallerCheck($clock, $stored);
    }

    public static function on(TestDatabase $database, ?UserProvider $users = null): self
    {
        $database->transaction->run(static function () use ($database): void {
            $database->transaction->execute("INSERT INTO session_store VALUES ('database', '2026-12-29 00:00:00')");
        });

        return self::inDatabase($database, $users);
    }

    public static function inRedis(TestDatabase $database, TestRedis $redis, ?UserProvider $users = null): self
    {
        $store = new ChosenSessionStore($database->transaction, $database->readSide, 'redis');
        $store->note();
        $stored = new RedisSessions($redis->client(), $database->transaction, $store, 3, null);

        return new self($database, new MovingClock(), $stored, $store, $users);
    }

    private static function inDatabase(TestDatabase $database, ?UserProvider $users = null): self
    {
        $stored = new SqlSessions($database->transaction, $database->readSide, 3, null);
        $store = new ChosenSessionStore($database->transaction, $database->readSide, 'database');

        return new self($database, new MovingClock(), $stored, $store, $users);
    }

    /** The servers start again with it. */
    public function moveTo(string $store): void
    {
        // The database keeps the milliseconds only, and a session can open in the same one.
        usleep(2_000);
        new ChosenSessionStore($this->database->transaction, $this->database->readSide, $store)->note();
        apcu_clear_cache();
    }

    public function onAnotherServer(): self
    {
        return self::inDatabase($this->database->again());
    }

    public function caller(): Caller
    {
        return $this->callers->authenticate('', '203.0.113.7')->caller;
    }

    public function signIn(string $userId, ?Caller $caller = null): NewSession
    {
        return $this->open(new SessionStart($userId), $caller);
    }

    public function open(SessionStart $start, ?Caller $caller = null): NewSession
    {
        $asks = $caller ?? $this->caller();

        return $this->database->transaction->run(fn(): NewSession => $this->start($asks, $start));
    }

    /** @return string the token */
    public function signInWithBadge(string $userId): string
    {
        $token = BearerToken::random();
        $now = $this->clock->now();
        $session = new Session($userId, new Proof('badge', null), '', $now, $now->modify('+2 days'));
        $this->database->transaction->run(fn() => $this->stored->add($token->hash, $session));

        return $token->value;
    }

    /** Inside of a transaction. */
    public function start(Caller $caller, SessionStart $start): NewSession
    {
        $answer = $this->sessions->start($caller, $start);

        return $answer instanceof NewSession ? $answer : throw new RuntimeException('A second proof is asked.');
    }

    public function refuseEarlierRequest(Caller $caller): void
    {
        $this->database->transaction->run(fn() => $this->sessions->refuseEarlierRequest($caller));
    }

    /** @param Closure(): void $then what the action does after */
    public function endAll(string $userId, ?Closure $then = null): void
    {
        $this->database->transaction->run(function () use ($userId, $then): void {
            $this->sessions->endAll($userId);

            if ($then !== null) {
                $then();
            }
        });
    }

    /** @param Closure(): void $work */
    public function serializably(Closure $work): void
    {
        $this->database->transaction->run($work, Isolation::Serializable);
    }

    /** The transaction then keeps the moment of this read. MySQL would lock the sessions, so it reads another table. */
    public function read(): void
    {
        $this->database->transaction->rows(Statement::of('SELECT id FROM crates', []));
    }

    public function endAllInAProgramThatIsKilled(string $userId): void
    {
        $child = pcntl_fork();

        if ($child === 0) {
            $this->onAnotherServer()->endAllThenDie($userId);
        }

        pcntl_waitpid($child, $status);

        if (!is_int($status) || !pcntl_wifsignaled($status)) {
            throw new RuntimeException('The program was not killed.');
        }
    }

    private function endAllThenDie(string $userId): void
    {
        $this->database->transaction->run(function () use ($userId): void {
            $this->database->transaction->afterCommit(static function (): void {
                posix_kill(posix_getpid(), SIGKILL);
            });
            $this->sessions->endAll($userId);
        });
    }

    public function holder(string $token): string
    {
        return $this->callers->authenticate("bearer {$token}", '203.0.113.7')->caller->id;
    }

    public function isByPassword(string $token): bool
    {
        return $this->callers->authenticate("Bearer {$token}", '203.0.113.7')->isByPassword();
    }

    /** @param int $total how many sessions this user has afterwards */
    public function fill(int $total): void
    {
        $columns = '(token_hash, id, user_id, method, created_at, expires_at)';
        $times = "'2026-12-29 09:00:00', '2027-12-29 09:00:00'";
        $this->change('DELETE FROM user_sessions');
        $values = implode(', ', array_map(
            static fn(int $number): string => "('{$number}', '{$number}', 'ada', 'password', {$times})",
            range(1, $total),
        ));
        $this->change("INSERT INTO user_sessions {$columns} VALUES {$values}");
    }

    /** @return array{int, int} the sessions of a full page, then the statements that it took */
    public function countList(): array
    {
        $source = new CountedSource($this->database->readSide);
        $reads = new Reads($source, $this->database->connection->engine, new Mappings([SessionView::class]));
        $input = new ListSessionsInput();
        $input->page = new PageRequest(PageRequest::MAX);
        $input->authorization = '';
        $caller = new Caller($this->clock->now(), 'ada');

        $list = new ListSessions(new SqlSessionList($reads, null));

        return [count($list->run($caller, $input)->items), $source->statements];
    }

    /** @return list<string> the column `value` of each line */
    public function values(string $sql): array
    {
        $rows = $this->database->readSide->rows(Statement::of($sql, []));

        return array_map(static fn(Row $row): string => $row->text('value'), $rows);
    }

    public function change(string $sql): void
    {
        $this->database->prepare($sql);
    }
}
