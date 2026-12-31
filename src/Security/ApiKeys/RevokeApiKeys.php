<?php

declare(strict_types=1);

namespace Orbel\Security\ApiKeys;

use Orbel\Application\Caller;

/** @internal */
final readonly class RevokeApiKeys
{
    public function __construct(private ApiKeys $apiKeys) {}

    public function run(Caller $caller): void
    {
        $this->apiKeys->revokeAll($caller->id);
    }
}
