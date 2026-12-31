<?php

declare(strict_types=1);

namespace Orbel\Security\Session;

use Orbel\Application\Caller;
use Orbel\Application\Page;
use Orbel\Domain\ListOf;

/** @internal */
final readonly class ListSessions
{
    public function __construct(private SessionList $sessions) {}

    /** @return Page<SessionView> */
    #[ListOf(SessionView::class)]
    public function run(Caller $caller, ListSessionsInput $input): Page
    {
        return $this->sessions->page($caller, $input);
    }
}
