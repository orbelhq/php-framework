<?php

declare(strict_types=1);

namespace Banquet\Invitations\Application;

use Banquet\Invitations\Domain\InvitationId;
use Orbel\Application\Caller;

interface InvitationQueries
{
    public function getLetter(Caller $caller, InvitationId $invitationId): InvitationLetter;
}
