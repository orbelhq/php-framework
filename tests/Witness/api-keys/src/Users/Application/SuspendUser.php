<?php

declare(strict_types=1);

namespace Payments\Users\Application;

use Orbel\Application\Caller;
use Orbel\Security\ApiKeys\ApiKeys;
use Orbel\Security\Sessions;
use Payments\Users\Domain\Errors\SuspensionRefused;
use Payments\Users\Domain\UserId;

/** It waits in its transaction, so that something else happens to this user meanwhile. */
final readonly class SuspendUser
{
    public function __construct(private Sessions $sessions, private ApiKeys $apiKeys) {}

    public function run(Caller $caller, UserId $userId, SuspendUserInput $input): void
    {
        $this->sessions->endAll($userId->value);
        $this->apiKeys->revokeAll($userId->value);
        sleep($input->seconds);
        SuspensionRefused::when($input->isRefused);
    }
}
