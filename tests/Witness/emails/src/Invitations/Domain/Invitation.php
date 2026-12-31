<?php

declare(strict_types=1);

namespace Banquet\Invitations\Domain;

use Banquet\Invitations\Domain\Events\InvitationCreated;
use Orbel\Domain\AggregateRoot;

final class Invitation extends AggregateRoot
{
    private function __construct(
        public readonly InvitationId $id,
        public readonly string $email,
        public readonly string $subject,
        public readonly string $text,
    ) {}

    public static function create(InvitationId $id, string $email, string $subject, string $text): self
    {
        $invitation = new self($id, $email, $subject, $text);
        $invitation->record(new InvitationCreated($invitation->id));

        return $invitation;
    }
}
