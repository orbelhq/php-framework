<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use Closure;
use LogicException;
use Orbel\Config\CoreSettings;
use Orbel\Security\CallerCheck;
use Orbel\Security\ChosenSessionStore;
use Orbel\Security\SessionFactory;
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
        CoreSettings $settings,
        ProjectNeeds $needs,
        ProjectDatabases $databases,
        ProjectStores $stores,
        private Substitutes $substitutes,
    ) {
        [$transaction, $reads] = [$databases->transaction, $databases->reads];
        $redis = $settings->stores->keepsSessionsInRedis() ? $stores->redis : null;
        $this->factory = new SessionFactory(
            $transaction,
            $reads,
            $substitutes->clock,
            $settings->sessionDays(),
            $settings->sessionsPerUser(),
            new ChosenSessionStore($transaction, $reads, $redis === null ? 'database' : 'redis'),
            $redis,
        );
        $this->stored = $needs->opensSessions ? $this->factory->stored : null;
        $this->chosenStore = $needs->opensSessions ? $this->factory->chosenStore : null;
        $this->callers = new CallerCheck($substitutes->clock, $substitutes->users ?? $this->stored);
        $this->userProvider = $needs->userProvider;
    }

    /**
     * @param class-string $action
     * @param Closure(class-string): object $build
     */
    public function sessionsFor(string $action, Closure $build): Sessions
    {
        $users = $this->userProvider === null ? null : self::provider(
            $this->substitutes->objects[UserProvider::class] ?? $build($this->userProvider),
        );

        return $this->factory->sessionsFor($action, $users);
    }

    private static function provider(object $users): UserProvider
    {
        return $users instanceof UserProvider
            ? $users
            : throw new LogicException($users::class . ' is not a UserProvider.');
    }
}
