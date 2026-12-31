<?php

declare(strict_types=1);

namespace Orbel\Notifications;

/** A company that carries e-mails, when it is not the SMTP server of `EMAIL_URL`. */
interface EmailProvider
{
    /** `$email->to` is never null here. */
    public function send(EmailMessage $email): void;
}
