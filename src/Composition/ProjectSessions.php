<?php

declare(strict_types=1);

namespace Orbel\Composition;

use Closure;
use LogicException;
use Orbel\Composition\Discovery\ProjectNeeds;
use Orbel\Config\CoreSettings;
use Orbel\Notifications\Push\PushDevices;
use Orbel\Routing\MfaExemptions;
use Orbel\Security\AccountPart;
use Orbel\Security\AccountParts;
use Orbel\Security\CallerCheck;
use Orbel\Security\Session\ChosenSessionStore;
use Orbel\Security\Session\SessionFactory;
use Orbel\Security\Session\SessionLimits;
use Orbel\Security\Session\SessionStore;
use Orbel\Security\Sessions;
use Orbel\Security\SignIn\Mfa;
use Orbel\Security\UserProvider;

/**
 * The sessions, as the settings of the project want them.
 *
 * @internal
 */
final readonly class ProjectSessions
{
    public SessionFactory $factory;

    /** None in a project that opens no session. */
    public ?SessionStore $stored;

    /** None in a project that opens no session. */
    public ?ChosenSessionStore $chosenStore;

    /** Says who has a session. */
    public CallerCheck $callers;

    public function __construct(
        private CoreSettings $settings,
        private ProjectNeeds $needs,
        private ProjectDatabases $databases,
        ProjectStores $stores,
        private Substitutes $substitutes,
    ) {
        [$transaction, $reads] = [$databases->transaction, $databases->reads];
        $redis = $settings->stores->keepsSessionsInRedis() ? $stores->redis : null;
        $this->factory = new SessionFactory(
            $transaction,
            $reads,
            $substitutes->clock,
            new SessionLimits($settings->sessionDays(), $settings->sessionsPerUser()),
            new ChosenSessionStore($transaction, $reads, $redis === null ? 'database' : 'redis'),
            $redis,
            $this->mfa(),
        );
        $this->stored = $needs->usesSessions ? $this->factory->stored : null;
        $this->chosenStore = $needs->usesSessions ? $this->factory->chosenStore : null;
        $this->callers = new CallerCheck(
            $substitutes->clock,
            $substitutes->users ?? $this->stored,
            $needs->packages->tokenVerifier(),
        );
    }

    /** The ones that the users registered. */
    public function devices(): PushDevices
    {
        return new PushDevices(
            $this->databases->transaction,
            $this->databases->reads,
            $this->substitutes->users ?? $this->factory->stored,
            $this->substitutes->clock,
            $this->settings->sessionDays(),
        );
    }

    /**
     * @param class-string $action
     * @param Closure(class-string): object $build
     */
    public function sessionsFor(string $action, Closure $build): Sessions
    {
        return $this->factory->sessionsFor($action, $this->users($build), $this->accountParts($build));
    }

    /**
     * @param Closure(class-string): object $build
     * @return array<class-string, object>
     */
    public function secondProofAction(Closure $build): array
    {
        return $this->factory->secondProofAction($this->users($build), $this->accountParts($build));
    }

    /** @return ?Mfa null when no package asks a second proof */
    private function mfa(): ?Mfa
    {
        $mfa = $this->needs->packages->mfa($this->databases->transaction);

        return $mfa === null ? null : MfaExemptions::addTo($mfa, $this->needs->routes);
    }

    /** @param Closure(class-string): object $build */
    private function users(Closure $build): ?UserProvider
    {
        $own = $this->needs->accountClasses->userProvider;
        $users = $this->substitutes->insteadOf(UserProvider::class, $own, $build);

        if ($users === null) {
            return null;
        }

        return $users instanceof UserProvider
            ? $users
            : throw new LogicException($users::class . ' is not a UserProvider.');
    }

    /** @param Closure(class-string): object $build */
    private function accountParts(Closure $build): AccountParts
    {
        [$transaction, $packages] = [$this->databases->transaction, $this->needs->packages];
        $own = array_map(
            static fn(string $class): AccountPart => self::part($build($class)),
            $this->needs->accountClasses->parts,
        );

        return new AccountParts(
            [...$own, ...$packages->accountParts($transaction)],
            $packages->partsEndedByNewPassword($transaction, $this->databases->outbox()),
        );
    }

    private static function part(object $part): AccountPart
    {
        return $part instanceof AccountPart
            ? $part
            : throw new LogicException($part::class . ' is not an AccountPart.');
    }
}
