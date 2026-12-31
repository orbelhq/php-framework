<?php

declare(strict_types=1);

namespace Orbel\Http\Message;

/** @internal */
final readonly class Request
{
    public string $path;

    public string $query;

    /**
     * @param array<string, string> $headers the names are in lower case
     * @param string $clientIp the address of the machine that calls
     */
    public function __construct(
        public string $method,
        string $url,
        private array $headers,
        public IncomingBody $body,
        public string $clientIp = '',
    ) {
        $parts = explode('?', $url, 2);
        $this->path = $parts[0];
        $this->query = $parts[1] ?? '';
    }

    /**
     * What two requests have in common when they ask for the same thing.
     *
     * @param iterable<string> $content what the body says, whatever its form
     */
    public function fingerprint(iterable $content): string
    {
        $hash = hash_init('sha256');
        hash_update($hash, implode("\n", [$this->method, $this->path, $this->query, '']));

        foreach ($content as $piece) {
            hash_update($hash, $piece);
        }

        return hash_final($hash);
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
