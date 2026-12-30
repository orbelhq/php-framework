<?php

declare(strict_types=1);

namespace Orbel\Security;

use RuntimeException;

/** The value was changed, or its key is no longer in `ENCRYPTION_KEY`. */
final class DecryptionFailed extends RuntimeException {}
