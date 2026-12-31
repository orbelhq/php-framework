<?php

declare(strict_types=1);

namespace PlainPayments\Users\Application;

use Orbel\Application\Caller;
use Orbel\Security\ApiKeys\ApiKeys;
use Orbel\Security\Sessions;
use PlainPayments\Users\Domain\Errors\SuspensionRefused;
use PlainPayments\Users\Domain\UserId;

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
