<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Idempotency;

use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Problem;
use UnexpectedValueException;

/**
 * What stays of a request with a key. Without this key, nobody can read it.
 *
 * @internal
 */
final readonly class StoredResponse
{
    public function __construct(public string $requestHash, public string $encrypted) {}

    public static function of(IdempotencyKey $key, OutgoingResponse $response): self
    {
        return new self($key->requestHash, $key->encrypter->encrypt(json_encode($response, JSON_THROW_ON_ERROR)));
    }

    public function read(IdempotencyKey $key): OutgoingResponse
    {
        if ($this->requestHash !== $key->requestHash) {
            throw new Problem(422, 'idempotency_key_reused', 'This key was used for another request.');
        }

        $parts = (array) json_decode($key->encrypter->decrypt($this->encrypted), true, flags: JSON_THROW_ON_ERROR);
        $status = $parts['status'] ?? null;
        $content = $parts['content'] ?? null;
        $headers = $parts['headers'] ?? null;

        if (!is_int($status) || !is_string($content) || !is_array($headers)) {
            throw new UnexpectedValueException('The stored response is not readable.');
        }

        $texts = [];

        foreach (array_filter($headers, is_string(...)) as $name => $value) {
            $texts[(string) $name] = $value;
        }

        return new OutgoingResponse($status, $content, $texts);
    }
}
