<?php

declare(strict_types=1);

namespace Orbel\Tests\Security;

use Desk\Badges\Application\SignInWithBadge;
use LogicException;
use Orbel\Application\Caller;
use Orbel\Application\PageRequest;
use Orbel\Persistence\Mapping\Mappings;
use Orbel\Persistence\Reads;
use Orbel\Security\AccountParts;
use Orbel\Security\CallerCheck;
use Orbel\Security\NewSession;
use Orbel\Security\NextStep;
use Orbel\Security\Session\ChosenSessionStore;
use Orbel\Security\Session\ListSessions;
use Orbel\Security\Session\ListSessionsInput;
use Orbel\Security\Session\SessionFactory;
use Orbel\Security\Session\SessionLimits;
use Orbel\Security\Session\SessionView;
use Orbel\Security\SessionStart;
use Orbel\Security\SignIn\FinishSignIn;
use Orbel\Security\SignIn\FinishSignInInput;
use Orbel\Security\SignIn\Mfa;
use Orbel\Security\SignIn\MfaEnrollments;
use Orbel\Security\SignIn\SecondProofs;
use Orbel\Tests\Clock\MovingClock;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Redis\TestRedis;

/** A project where a password asks for a second proof, and a badge does not. */
final readonly class MfaSite
{
    public const string RIGHT_CODE = '123456';

    public MovingClock $clock;

    public MfaEnrollments $enrollments;

    public SecondProofs $secondProofs;

    public Users $users;

    private SessionFactory $sessions;

    /** @param ?Mfa $mfa null before the project asks it */
    private function __construct(public TestDatabase $database, private ?TestRedis $redis, ?Mfa $mfa)
    {
        $this->clock = new MovingClock();
        $this->users = new Users();
        $this->enrollments = new MfaEnrollments($database->transaction);
        $this->secondProofs = new SecondProofs($database->transaction, $mfa ?? self::mfa(), $this->enrollments);
        $name = $redis === null ? 'database' : 'redis';
        $store = new ChosenSessionStore($database->transaction, $database->readSide, $name);
        $store->note();
        $this->sessions = new SessionFactory(
            $database->transaction,
            $database->readSide,
            $this->clock,
            new SessionLimits(2, 3),
            $store,
            $redis?->client(),
            $mfa,
        );
    }

    public static function on(TestDatabase $database, ?TestRedis $redis = null): self
    {
        return new self($database, $redis, self::mfa());
    }

    public static function beforeTheMfa(TestDatabase $database, ?TestRedis $redis = null): self
    {
        return new self($database, $redis, null);
    }

    private static function mfa(): Mfa
    {
        return new Mfa(new Phones(['ada' => [self::RIGHT_CODE]]), [SignInWithBadge::class]);
    }

    public function withoutExemption(): self
    {
        return new self($this->database, $this->redis, new Mfa(self::mfa()->step, []));
    }

    public function withMfa(): self
    {
        return self::on($this->database, $this->redis);
    }

    public function caller(): Caller
    {
        return new Caller($this->clock->now(), address: '203.0.113.7');
    }

    public function firstProof(SessionStart $start, string $action = 'Shop\SignIn'): NewSession|NextStep
    {
        $sessions = $this->sessions->sessionsFor($action, $this->users, new AccountParts());

        return $this->database->transaction->run(
            fn(): NewSession|NextStep => $sessions->start($this->caller(), $start),
        );
    }

    /** @return string the token of the sign in that waits */
    public function begin(string $userId): string
    {
        $answer = $this->firstProof(new SessionStart($userId, 'Phone'));

        return $answer instanceof NextStep ? $answer->mfaToken : throw new LogicException('No second proof is asked.');
    }

    /** @return string the token of its session */
    public function finish(string $mfaToken, string $code = self::RIGHT_CODE, ?Caller $caller = null): string
    {
        $input = new FinishSignInInput();
        $input->mfaToken = $mfaToken;
        $input->code = $code;
        $action = $this->sessions->secondProofAction($this->users, new AccountParts())[FinishSignIn::class] ?? null;

        return $action instanceof FinishSignIn
            ? $action->run($caller ?? $this->caller(), $input)->token
            : throw new LogicException('No second proof is asked.');
    }

    public function endAll(string $userId): void
    {
        $sessions = $this->sessions->sessionsFor('Shop\SuspendUser', null, new AccountParts());
        $this->database->transaction->run(static fn() => $sessions->endAll($userId));
    }

    /** What decides which devices receive a push. */
    public function countOpen(string $userId): int
    {
        return count($this->sessions->stored->openOf($userId, $this->clock->now()));
    }

    /** What the user sees. */
    public function countListed(string $userId): int
    {
        $reads = new Reads(
            $this->database->readSide,
            $this->database->connection->engine,
            new Mappings([SessionView::class]),
        );
        $list = $this->sessions->coreActions($reads)[ListSessions::class] ?? null;
        $input = new ListSessionsInput();
        $input->page = new PageRequest(PageRequest::MAX);
        $input->authorization = '';

        return $list instanceof ListSessions
            ? count($list->run(new Caller($this->clock->now(), $userId), $input)->items)
            : throw new LogicException('Nothing lists the sessions.');
    }

    public function holder(string $token): string
    {
        $callers = new CallerCheck($this->clock, $this->sessions->stored);

        return $callers->authenticate("Bearer {$token}", '203.0.113.7')->caller->id;
    }
}
