<?php

declare(strict_types=1);

namespace Orbel\Cache;

use RuntimeException;

/**
 * Thrown by a counter that counts as many keys as it can hold, and that was given a new one: nothing was counted.
 */
final class CounterFullException extends RuntimeException {}
