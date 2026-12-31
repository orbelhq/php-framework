<?php

declare(strict_types=1);

namespace Orbel\Http\Message;

use Closure;

/** @internal */
final readonly class Request
{
    public string $path;

    public string $query;

    /**
     * @param array<string, string> $headers the names are in lower case
     * @param Closure(int): string $body it reads this number of bytes at most
     * @param string $clientIp the address of the machine that calls
     */
    public function __construct(
        public string $method,
        string $url,
        private array $headers,
        public Closure $body,
        public string $clientIp = '',
    ) {
        $parts = explode('?', $url, 2);
        $this->path = $parts[0];
        $this->query = $parts[1] ?? '';
    }

    /** What two requests have in common when they ask for the same thing. */
    public function fingerprint(int $maxBytes): string
    {
        return hash('sha256', implode("\n", [$this->method, $this->path, $this->query, ($this->body)($maxBytes)]));
    }

    public function has(string $header): bool
    {
        return isset($this->headers[strtolower($header)]);
    }

    public function header(string $name): string
    {
        return $this->headers[strtolower($name)] ?? '';
    }
}
