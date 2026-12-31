<?php

declare(strict_types=1);

namespace Orbel\Composition\Discovery;

use Orbel\Security\AccountPart;
use Orbel\Security\UserProvider;

/**
 * What a project writes about the accounts of its users, for the core and the packages.
 *
 * @internal
 */
final readonly class AccountClasses
{
    /** @var ?class-string<UserProvider> null when the project does not write it */
    public ?string $userProvider;

    /** @var list<class-string<AccountPart>> what ends with the sessions of a user */
    public array $parts;

    public function __construct(ProjectFolder $project)
    {
        $this->userProvider = $project->ownClassOf(UserProvider::class, 'J64');
        $this->parts = $project->infrastructureOf(AccountPart::class);
    }
}
