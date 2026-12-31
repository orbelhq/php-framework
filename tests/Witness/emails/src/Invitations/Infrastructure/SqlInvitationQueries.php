<?php

declare(strict_types=1);

namespace Banquet\Invitations\Infrastructure;

use Banquet\Invitations\Application\InvitationLetter;
use Banquet\Invitations\Application\InvitationQueries;
use Banquet\Invitations\Domain\InvitationId;
use Orbel\Application\Caller;
use Orbel\Persistence\Reads;
use Override;

final readonly class SqlInvitationQueries implements InvitationQueries
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function getLetter(Caller $caller, InvitationId $invitationId): InvitationLetter
    {
        return $this->reads->get(InvitationLetter::class, 'FROM invitations WHERE id = ?', $invitationId);
    }
}
