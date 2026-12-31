<?php

declare(strict_types=1);

namespace Orbel\Redis;

use InvalidArgumentException;
use SensitiveParameter;

/** @internal */
final readonly class RedisUrl
{
    private const int USUAL_PORT = 6_379;

    private function __construct(
        public string $host,
        public int $port,
        public int $database,
        public ?string $user,
        #[SensitiveParameter]
        public string $password,
    ) {}

    public static function of(#[SensitiveParameter] string $url): self
    {
        $parts = preg_match('#\Arediss?://[^/?\#]+(?:/\d{0,4})?\z#', $url) === 1 ? parse_url($url) : [];
        $host = $parts['host'] ?? '';
        $user = rawurldecode($parts['user'] ?? '');
        $password = rawurldecode($parts['pass'] ?? '');

        if ($host === '' || $user !== '' && $password === '') {
            throw new InvalidArgumentException(
                'REDIS_URL is written as redis://host:6379, or rediss://user:password@host:6379 to encrypt (R1).',
            );
        }

        return new self(
            str_starts_with($url, 'rediss:') ? "tls://{$host}" : $host,
            $parts['port'] ?? self::USUAL_PORT,
            (int) ltrim($parts['path'] ?? '', '/'),
            $user === '' ? null : $user,
            $password,
        );
    }
}
