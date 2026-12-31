<?php

declare(strict_types=1);

namespace Orbel\Notifications;

use RuntimeException;

/** The company does not know this device any more, so the core forgets it. */
final class UnknownDevice extends RuntimeException {}
