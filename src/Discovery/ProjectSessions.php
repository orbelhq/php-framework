<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use Closure;
use LogicException;
use Orbel\Config\CoreSettings;
use Orbel\Notifications\PushDevices;
use Orbel\Package\Services;
use Orbel\Routing\MfaExemptions;
use Orbel\Security\CallerCheck;
use Orbel\Security\ChosenSessionStore;
use Orbel\Security\Mfa;
use Orbel\Security\SessionFactory;
use Orbel\Security\SessionLimits;
use Orbel\Security\Sessions;
use Orbel\Security\SessionStore;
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

    /** @var ?class-string<UserProvider> */
    private ?string $userProvider;

    public function __construct(
        private CoreSettings $settings,
        ProjectNeeds $needs,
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
            $this->mfa($needs),
        );
        $this->stored = $needs->opensSessions ? $this->factory->stored : null;
        $this->chosenStore = $needs->opensSessions ? $this->factory->chosenStore : null;
        $this->callers = new CallerCheck($substitutes->clock, $substitutes->users ?? $this->stored);
        $this->userProvider = $needs->userProvider;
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
        return $this->factory->sessionsFor($action, $this->users($build));
    }

    /**
     * @param Closure(class-string): object $build
     * @return array<class-string, object>
     */
    public function secondProofAction(Closure $build): array
    {
        return $this->factory->secondProofAction($this->users($build));
    }

    public function lentToPackages(): Services
    {
        return new Services(
            $this->databases->transaction,
            fn(string $action): Sessions => $this->factory->sessionsFor($action, null),
        );
    }

    /** @return ?Mfa null when no package asks a second proof */
    private function mfa(ProjectNeeds $needs): ?Mfa
    {
        $mfa = $needs->packages->mfa($this->databases->transaction);

        return $mfa === null ? null : MfaExemptions::addTo($mfa, $needs->routes);
    }

    /** @param Closure(class-string): object $build */
    private function users(Closure $build): ?UserProvider
    {
        return $this->userProvider === null ? null : self::provider(
            $this->substitutes->objects[UserProvider::class] ?? $build($this->userProvider),
        );
    }

    private static function provider(object $users): UserProvider
    {
        return $users instanceof UserProvider
            ? $users
            : throw new LogicException($users::class . ' is not a UserProvider.');
    }
}
