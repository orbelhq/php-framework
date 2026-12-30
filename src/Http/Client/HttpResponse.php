<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use JsonException;
use Orbel\Files\FileContent;

/** What another service answered. */
final readonly class HttpResponse
{
    /** The service answers that it did nothing. */
    private const array NOTHING_DONE = [401, 402, 403, 429, 503];

    /**
     * @internal
     * @param array<string, string> $headers by name, in lower case
     */
    public function __construct(public int $status, public string $body = '', private array $headers = []) {}

    public function header(string $name): string
    {
        return $this->headers[strtolower($name)] ?? '';
    }

    /**
     * @return array<mixed>
     * @throws ServiceFailed when the service did not answer an object or a list
     */
    public function json(): array
    {
        $read = $this->decoded(JSON_OBJECT_AS_ARRAY);

        return is_array($read) ? $read : throw new ServiceFailed('The answer of the service is not JSON.', $this);
    }

    /**
     * Checks the answer as an input. A field `$trackingNumber` also reads `tracking_number`.
     *
     * @template T of object
     * @param class-string<T> $type
     * @return T
     * @throws ServiceFailed when a field is missing or wrong
     */
    public function read(string $type): object
    {
        return new AnswerReader($this, $type)->one($this->decoded());
    }

    /**
     * Checks each object of a list, as `read()` does for one.
     *
     * @template T of object
     * @param class-string<T> $type
     * @return list<T>
     * @throws ServiceFailed when a field is missing or wrong
     */
    public function readList(string $type): array
    {
        return new AnswerReader($this, $type)->all($this->decoded());
    }

    /** The whole answer as a file. The project gives the name: the one of the service can be anything. */
    public function file(string $name): FileContent
    {
        $type = $this->header('Content-Type');

        return new FileContent($name, $type === '' ? 'application/octet-stream' : $type, $this->body);
    }

    /**
     * @internal
     * @throws ServiceFailed|ServiceUnavailable when it is not a success
     */
    public function orThrow(string $says): self
    {
        if ($this->status >= 200 && $this->status < 300) {
            return $this;
        }

        throw in_array($this->status, self::NOTHING_DONE, true)
            ? new ServiceUnavailable($says, $this)
            : new ServiceFailed($says, $this);
    }

    /** @return array{status: int} never what a service says about a person (B46) */
    public function __debugInfo(): array
    {
        return ['status' => $this->status];
    }

    private function decoded(int $flags = 0): mixed
    {
        try {
            return json_decode($this->body, flags: $flags | JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new ServiceFailed('The answer of the service is not JSON.', $this);
        }
    }
}
