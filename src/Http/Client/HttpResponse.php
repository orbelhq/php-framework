<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use DateTimeImmutable;
use DateTimeZone;
use JsonException;
use Orbel\Files\FileContent;
use Orbel\Http\Message\ExactJson;

/** What another service answered. */
final readonly class HttpResponse
{
    /** The service answers that it did nothing. */
    private const array NOTHING_DONE = [401, 402, 403, 429, 503];

    private const string DATE = 'D, d M Y H:i:s \G\M\T';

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
     * https://www.rfc-editor.org/rfc/rfc9110#field.retry-after
     *
     * @internal
     * @return ?int in seconds, null when the service asked for nothing
     */
    public function retryAfter(): ?int
    {
        $asked = $this->header('retry-after');

        if (preg_match('/\A\d{1,9}\z/', $asked) === 1) {
            return (int) $asked;
        }

        $date = DateTimeImmutable::createFromFormat(self::DATE, $asked, new DateTimeZone('UTC'));

        return $date === false ? null : max(0, $date->getTimestamp() - time());
    }

    /**
     * A number with a point is a text, `'12.5'`, that keeps its digits.
     *
     * @return array<mixed>
     * @throws ServiceFailed when the service did not answer an object or a list
     */
    public function json(): array
    {
        try {
            return ExactJson::readArrays($this->body);
        } catch (JsonException) {
            throw $this->isNotJson();
        }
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
        return new AnswerReader($this, $type)->one($this->exactJson());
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
        return new AnswerReader($this, $type)->all($this->exactJson());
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

    private function exactJson(): mixed
    {
        try {
            return ExactJson::read($this->body);
        } catch (JsonException) {
            throw $this->isNotJson();
        }
    }

    private function isNotJson(): ServiceFailed
    {
        return new ServiceFailed('The answer of the service is not JSON.', $this);
    }
}
