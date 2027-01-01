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
     * @param list<string> $headers the ones that give a field
     * @param iterable<string> $content what the body says, whatever its form
     */
    public function fingerprint(array $headers, iterable $content): string
    {
        $hash = hash_init('sha256');
        $fields = array_map(fn(string $name): string => "{$name}:{$this->header($name)}", $headers);
        hash_update($hash, implode("\n", [$this->method, $this->path, $this->query, ...$fields, '']));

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
