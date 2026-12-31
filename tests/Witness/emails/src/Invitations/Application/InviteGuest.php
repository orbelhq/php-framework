<?php

declare(strict_types=1);

namespace Banquet\Invitations\Application;

use Banquet\Invitations\Domain\Invitation;
use Banquet\Invitations\Domain\InvitationId;
use Banquet\Invitations\Domain\InvitationRepository;
use Orbel\Application\Caller;

final readonly class InviteGuest
{
    public function __construct(private InvitationRepository $invitations) {}

    public function run(Caller $caller, InvitationInput $input): InvitationView
    {
        $invitation = Invitation::create(InvitationId::new(), $input->email, $input->subject, $input->text);
        $this->invitations->save($invitation);

        return new InvitationView($invitation->id);
    }
}
