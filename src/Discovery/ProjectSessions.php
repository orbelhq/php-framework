<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use Orbel\Config\Settings;
use Orbel\Security\ChosenSessionStore;
use Orbel\Security\SessionFactory;
use Orbel\Security\SqlSessions;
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
    public ?SqlSessions $stored;

    /** None in a project that opens no session. */
    public ?ChosenSessionStore $chosenStore;

    public function __construct(
        Settings $settings,
        ProjectNeeds $needs,
        ProjectDatabases $databases,
        ClockInterface $clock,
    ) {
        [$transaction, $reads] = [$databases->transaction, $databases->reads];
        $this->factory = new SessionFactory(
            $transaction,
            $reads,
            $clock,
            $settings->sessionDays(),
            $settings->sessionsPerUser(),
            new ChosenSessionStore($transaction, $reads, $settings->stores->sessions()),
        );
        $this->stored = $needs->opensSessions ? $this->factory->stored : null;
        $this->chosenStore = $needs->opensSessions ? $this->factory->chosenStore : null;
    }
}
