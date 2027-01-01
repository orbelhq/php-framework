<?php

declare(strict_types=1);

namespace Orbel\Testing;

use Orbel\Notifications\EmailMessage;
use Orbel\Notifications\EmailProvider;
use Override;

/**
 * Takes the place of `EMAIL_URL`, so that a test never writes to somebody.
 *
 * @internal
 */
final class TestMailServer implements EmailProvider
{
    /** @var list<EmailMessage> the oldest first */
    public private(set) array $emails = [];

    #[Override]
    public function send(EmailMessage $email): void
    {
        $email->refuseWrongParts();
        $this->emails[] = $email;
    }
}
