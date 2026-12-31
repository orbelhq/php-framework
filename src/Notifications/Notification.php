<?php

declare(strict_types=1);

namespace Orbel\Notifications;

/**
 * A message to a person. Each public method is a channel, such as `toSms`: it receives the caller and the fields of the
 * event, and gives the message. It changes nothing and sends nothing.
 */
abstract readonly class Notification {}
