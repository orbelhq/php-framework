<?php

declare(strict_types=1);

namespace Orbel\Routing;

use DateTimeImmutable;
use InvalidArgumentException;
use Orbel\Http\Date;
use Psr\Http\Message\ResponseInterface;

/**
 * The end of a version of the API, announced on each of its responses (RFC 9745, RFC 8594).
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Deprecation
{
    private const string HTTP_DATE = 'D, d M Y H:i:s \G\M\T';

    private DateTimeImmutable $since;

    private ?DateTimeImmutable $sunset;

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

    public function announce(ResponseInterface $response): ResponseInterface
    {
        $response = $response->withHeader('Deprecation', '@' . $this->since->getTimestamp());

        return $this->sunset === null
            ? $response
            : $response->withHeader('Sunset', $this->sunset->format(self::HTTP_DATE));
    }

    private static function day(string $text): DateTimeImmutable
    {
        return Date::parse($text)
            ?? throw new InvalidArgumentException(sprintf('"%s" is not a date: write it 2027-07-01.', $text));
    }
}
