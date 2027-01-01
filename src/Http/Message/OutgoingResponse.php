<?php

declare(strict_types=1);

namespace Orbel\Http\Message;

use Iterator;
use LogicException;

final readonly class OutgoingResponse
{
    /** The ones of the core, then the ones that say how the server sends the answer. */
    private const array RESERVED = [
        'access-control-allow-credentials', 'access-control-allow-headers', 'access-control-allow-methods',
        'access-control-allow-origin', 'access-control-expose-headers', 'access-control-max-age',
        'allow', 'cache-control', 'content-type', 'deprecation', 'etag', 'location', 'ratelimit', 'ratelimit-policy',
        'retry-after', 'strict-transport-security', 'sunset', 'www-authenticate', 'x-content-type-options',
        'x-request-id',
        'connection', 'content-encoding', 'content-length', 'content-range', 'date', 'keep-alive', 'trailer',
        'transfer-encoding', 'upgrade',
    ];

    /**
     * @internal
     * @param array<string, string> $headers
     * @param string $errorCode the code of the error, when there is one
     * @param ?Iterator<string> $pieces of a large content, in place of `$content`
     */
    public function __construct(
        public int $status,
        public string $content = '',
        public array $headers = [],
        public string $errorCode = '',
        public ?Iterator $pieces = null,
        /** @internal Why it is an error: only the logs say it. */
        public string $reason = '',
    ) {}

    public function withHeader(string $name, string $value): self
    {
        if (self::isOfTheCore($name) || array_key_exists(strtolower($name), array_change_key_case($this->headers))) {
            throw new LogicException(
                "{$name} belongs to the core, or the answer already has it: a middleware only adds (E20).",
            );
        }

        if (preg_match('/\A[a-z][a-z0-9-]*\z/i', $name) !== 1 || preg_match('/[^\x20-\x7e]/', $value) === 1) {
            throw new LogicException("{$name} is not a header, or its value is not visible ASCII (E20).");
        }

        return clone($this, ['headers' => [...$this->headers, $name => $value]]);
    }

    /** @internal */
    public static function isOfTheCore(string $header): bool
    {
        return in_array(strtolower($header), self::RESERVED, true);
    }

    /**
     * @internal
     * @param array<string, string> $headers
     */
    public function withHeadersOfTheCore(array $headers): self
    {
        return clone($this, ['headers' => [...$this->headers, ...$headers]]);
    }

    /**
     * @internal
     * @param self $other the same answer, with more headers
     */
    public function withHeadersOf(self $other): self
    {
        $response = $this;

        foreach (array_diff_key($other->headers, $this->headers) as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        return $response;
    }
}
