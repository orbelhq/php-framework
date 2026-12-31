<?php

declare(strict_types=1);

namespace Orbel\Security\Limits;

use RuntimeException;

/** @internal */
final class ConcurrencyLimitReached extends RuntimeException {}
