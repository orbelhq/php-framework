<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use Orbel\Config\CoreSettings;
use Orbel\Security\ChosenSessionStore;
use Orbel\Security\SessionFactory;
use Orbel\Security\SessionStore;
use Psr\Clock\ClockInterface;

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

    public function __construct(
        CoreSettings $settings,
        ProjectNeeds $needs,
        ProjectDatabases $databases,
        ClockInterface $clock,
        ProjectStores $stores,
    ) {
        [$transaction, $reads] = [$databases->transaction, $databases->reads];
        $redis = $settings->stores->keepsSessionsInRedis() ? $stores->redis : null;
        $this->factory = new SessionFactory(
            $transaction,
            $reads,
            $clock,
            $settings->sessionDays(),
            $settings->sessionsPerUser(),
            new ChosenSessionStore($transaction, $reads, $redis === null ? 'database' : 'redis'),
            $redis,
        );
        $this->stored = $needs->opensSessions ? $this->factory->stored : null;
        $this->chosenStore = $needs->opensSessions ? $this->factory->chosenStore : null;
    }
}
