<?php

declare(strict_types=1);

namespace Orbel\Cache;

use Psr\SimpleCache\CacheInterface;

/** Another place for the cache: a class of the project, in the infrastructure of the domain that uses the cache. */
interface CacheStore
{
    /** @return string the word of CACHE_STORE that chooses it */
    public static function name(): string;

    public function open(): CacheInterface;
}
