<?php

declare(strict_types=1);

namespace Orbel\Redis;

use RuntimeException;

/**
 * Redis does not answer, or refuses, for example because it is full.
 *
 * @internal
 */
final class RedisUnavailable extends RuntimeException {}
