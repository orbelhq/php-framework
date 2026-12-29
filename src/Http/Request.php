<?php

declare(strict_types=1);

namespace Orbel\Http;

use Closure;

/** @internal */
final readonly class Request
{
    public string $path;

    public string $query;

    /**
     * @param array<string, string> $headers the names are in lower case
     * @param Closure(int): string $body it reads this number of bytes at most
     */
    public function __construct(
        public string $method,
        string $url,
        private array $headers,
        public Closure $body,
    ) {
        $parts = explode('?', $url, 2);
        $this->path = $parts[0];
        $this->query = $parts[1] ?? '';
    }

    public function header(string $name): string
    {
        return $this->headers[strtolower($name)] ?? '';
    }
}
