<?php

declare(strict_types=1);

namespace Orbel\Composition\Package;

use Orbel\Http\Server\Exchange\Origins;
use Orbel\Http\Server\Tools\ToolAccess;
use Orbel\Observability\Export\ServiceResource;
use Orbel\Security\TokenVerifier;

/**
 * What the core lends to the package that answers an AI.
 *
 * @internal
 */
final readonly class ToolServices
{
    /** @param ?TokenVerifier $outsideAccounts null when the users have their account in this project */
    public function __construct(
        public ToolAccess $access,
        public Origins $origins,
        public ServiceResource $service,
        public ?TokenVerifier $outsideAccounts,
    ) {}
}
