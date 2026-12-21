<?php

declare(strict_types=1);

namespace Orbel\Cache;

use Psr\SimpleCache\CacheException as PsrCacheException;
use RuntimeException;

/**
 * Thrown when an entry of the cache exists and cannot be read or deleted; the previous exception says why.
 */
final class CacheException extends RuntimeException implements PsrCacheException {}
