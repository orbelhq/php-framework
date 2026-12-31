<?php

declare(strict_types=1);

namespace Orbel\Notifications;

/**
 * A company that sends pushes. Its class calls it with `Http`, once for each device, and lets the errors through. When
 * the company does not know this device any more, it throws `UnknownDevice`: a 410 already says it.
 */
interface PushProvider
{
    public function send(PushMessage $push): void;
}
