<?php

declare(strict_types=1);

namespace Banquet\Invitations\Infrastructure;

use Banquet\Invitations\Domain\Invitation;
use Banquet\Invitations\Domain\InvitationRepository;
use Orbel\Persistence\Database;
use Override;

final readonly class SqlInvitationRepository implements InvitationRepository
{
    public function __construct(private Database $database) {}

    #[Override]
    public function save(Invitation $invitation): void
    {
        $this->database->save('invitations', $invitation);
    }
}
