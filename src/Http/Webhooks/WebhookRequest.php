<?php

declare(strict_types=1);

namespace Orbel\Http\Webhooks;

use Closure;
use DateTimeImmutable;
use JsonException;
use Orbel\Http\Message\ExactJson;
use Orbel\Http\Message\JsonValues;
use Orbel\Http\Message\Problem;
use stdClass;

/** What arrived, before the core knows who sent it. */
final readonly class WebhookRequest
{
    private const int MOST_SECONDS = 300;

    /**
     * @internal
     * @param Closure(string): string $headers
     */
    public function __construct(
        /** The bytes that the service signed. */
        public string $body,
        private DateTimeImmutable $now,
        private Closure $headers,
        private int $maxBytes,
    ) {}

    /** Empty when the service did not send it. */
    public function header(string $name): string
    {
        return ($this->headers)($name);
    }

    /** @param string $time in seconds since 1970: five minutes ago at most, or ahead */
    public function isRecent(string $time): bool
    {
        return preg_match('/\A\d{1,12}\z/', $time) === 1
            && abs($this->now->getTimestamp() - (int) $time) <= self::MOST_SECONDS;
    }

    /**
     * A number with a point is a text, `'12.5'`, that keeps its digits.
     *
     * @return array<mixed>
     */
    public function json(): array
    {
        return $this->orRefuse(fn(): array => ExactJson::readArrays($this->body));
    }

    /**
     * @internal
     * @return array<mixed> what `json()` gives, where a number is never read as a text
     */
    public function exactJson(): array
    {
        return $this->orRefuse(function (): array {
            $read = ExactJson::read($this->body);

            return match (true) {
                $read instanceof stdClass => get_object_vars($read),
                is_array($read) => $read,
                default => throw new JsonException('Not an object or a list.'),
            };
        });
    }

    /**
     * @param Closure(): array<mixed> $read
     * @return array<mixed>
     */
    private function orRefuse(Closure $read): array
    {
        try {
            JsonValues::refuseTooMany($this->maxBytes, $this->body, ExactJson::DEEPEST);

            return $read();
        } catch (JsonException) {
            throw new Problem(400, 'invalid_json', 'The body must be JSON.');
        }
    }
}
