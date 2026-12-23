<?php

declare(strict_types=1);

namespace Orbel\Http;

use DateTimeImmutable;
use InvalidArgumentException;
use Orbel\Codec\Date;
use Psr\Http\Message\ResponseInterface;

/**
 * The end of a version of the API, announced on each of its responses (RFC 9745, RFC 8594).
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Deprecation
{
    private readonly DateTimeImmutable $since;

    private readonly ?DateTimeImmutable $sunset;

    /** The page that says what to do, empty without one. */
    private string $link = '';

    /**
     * @param string $since the day that it is deprecated, `YYYY-MM-DD`, at midnight UTC
     * @param string|null $sunset the day that it stops answering
     *
     * @throws InvalidArgumentException when one is not a date, or the sunset comes first
     */
    public function __construct(string $since, ?string $sunset)
    {
        $this->since = self::day($since);
        $this->sunset = $sunset === null ? null : self::day($sunset);

        if ($this->sunset !== null && $this->sunset < $this->since) {
            throw new InvalidArgumentException('A version stops answering after it is deprecated, not before.');
        }
    }

    /**
     * The same end, with the page that explains it (RFC 9745 §3, RFC 8594 §6).
     *
     * @throws InvalidArgumentException when it is not a URL
     */
    public function explainedBy(string $url): self
    {
        $deprecation = clone $this;
        $deprecation->link = preg_match('#^https?://[^\s<>"]+\z#', $url) === 1
            ? $url
            : throw new InvalidArgumentException(sprintf('"%s" is not a link: write it https://...', $url));

        return $deprecation;
    }

    public function announce(ResponseInterface $response): ResponseInterface
    {
        $response = $response->withHeader('Deprecation', '@' . $this->since->getTimestamp());
        $response = $this->sunset === null
            ? $response
            : $response->withHeader('Sunset', Date::http($this->sunset));

        return $this->link === '' ? $response : $response->withAddedHeader('Link', sprintf(
            '<%s>; rel="%s"',
            $this->link,
            $this->sunset === null ? 'deprecation' : 'deprecation sunset',
        ));
    }

    private static function day(string $text): DateTimeImmutable
    {
        return Date::parse($text)
            ?? throw new InvalidArgumentException(sprintf('"%s" is not a date: write it 2027-07-01.', $text));
    }
}
