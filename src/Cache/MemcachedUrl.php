<?php

declare(strict_types=1);

namespace Orbel\Cache;

use InvalidArgumentException;

/** @internal */
final readonly class MemcachedUrl
{
    private const int USUAL_PORT = 11_211;

    private function __construct(public string $host, public int $port) {}

    public static function of(string $url): self
    {
        $parts = preg_match('#\Amemcached://[^/?\#@]+\z#', $url) === 1 ? parse_url($url) : [];
        $host = $parts['host'] ?? '';

        if ($host === '') {
            throw new InvalidArgumentException('MEMCACHED_URL is written as memcached://host:11211 (R7).');
        }

        return new self(trim($host, '[]'), $parts['port'] ?? self::USUAL_PORT);
    }
}
