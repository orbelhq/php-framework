<?php

declare(strict_types=1);

namespace Orbel\Routing;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Orbel\Http\Date;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Resolves the requested API version and announces deprecated versions (RFC 9745, RFC 8594).
 */
final class VersionPolicy
{
    /** A path that starts with a version, such as `/v1/users`: its number. */
    private const string VERSIONED = '#^/v(0|[1-9][0-9]*)(?:/|\z)#';

    private const string HTTP_DATE = 'D, d M Y H:i:s \\G\\M\\T';

    private const string INVALID = 'Write config/versions.php as '
        . "'deprecated' => [1 => ['deprecation' => 'YYYY-MM-DD', 'sunset' => 'YYYY-MM-DD' or null]], "
        . 'with no sunset before its deprecation (RFC 9745).';

    /** @var array<int, array{deprecation: DateTimeImmutable, sunset: ?DateTimeImmutable}> */
    private array $deprecated = [];

    public function deprecate(int $version, DateTimeImmutable $deprecation, ?DateTimeImmutable $sunset = null): void
    {
        $this->deprecated[$version] = ['deprecation' => $deprecation, 'sunset' => $sunset];
    }

    public function isDeprecated(?int $version): bool
    {
        return $version !== null && isset($this->deprecated[$version]);
    }

    /**
     * Deprecates the versions of `config/versions.php`, which `orbel version:deprecate` writes:
     * `'deprecated' => [1 => ['deprecation' => '2026-12-19', 'sunset' => '2027-07-01']]`. Each date is midnight
     * UTC, whatever the timezone of the server.
     *
     * @throws InvalidArgumentException when an entry is not a version with such dates: the application stops
     */
    public function deprecateFromConfig(mixed $deprecated): void
    {
        foreach (self::entries($deprecated) as $version => $dates) {
            $this->deprecateEntry($version, $dates);
        }
    }

    /**
     * The dates of an entry of `config/versions.php`: a `deprecation` date, with no `sunset` (absent or null) or one
     * not before it. Null for any other entry, such as a sunset before its deprecation or `2027-02-30`.
     *
     * @internal `orbel version:deprecate` reads the config with it, as the application does.
     *
     * @return ?array{deprecation: DateTimeImmutable, sunset: ?DateTimeImmutable}
     */
    public static function datesOf(mixed $entry): ?array
    {
        return is_array($entry) ? self::datesIn($entry) : null;
    }

    /**
     * Adds the `/v{n}` prefix from the `Accept-Version` header when the path has none.
     */
    public function resolve(ServerRequestInterface $request): ServerRequestInterface
    {
        $uri = $request->getUri();
        $version = $this->isVersioned($uri->getPath()) ? '' : ltrim($request->getHeaderLine('Accept-Version'), 'v');

        return ctype_digit($version)
            ? $request->withUri($uri->withPath('/v' . (int) $version . '/' . ltrim($uri->getPath(), '/')))
            : $request;
    }

    /**
     * Whether the path starts with a version, such as `/v1/users`. Any other path depends on `Accept-Version`.
     */
    public function isVersioned(string $path): bool
    {
        return self::versionOf($path) !== null;
    }

    /**
     * Adds `Deprecation` and `Sunset` to any response of a deprecated version, an error or a path that no route
     * matches too: the version is the one of the path, or of `Accept-Version`.
     */
    public function announce(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return $this->decorate($response, self::versionOf($this->resolve($request)->getUri()->getPath()));
    }

    private static function versionOf(string $path): ?int
    {
        return preg_match(self::VERSIONED, $path, $found) === 1 ? (int) $found[1] : null;
    }

    public function decorate(ResponseInterface $response, ?int $version): ResponseInterface
    {
        $policy = $this->policyOf($version);

        return $policy === null ? $response : self::announced($response, $policy);
    }

    /**
     * @return array{deprecation: DateTimeImmutable, sunset: ?DateTimeImmutable}|null
     */
    private function policyOf(?int $version): ?array
    {
        return $version === null ? null : ($this->deprecated[$version] ?? null);
    }

    /**
     * @param array{deprecation: DateTimeImmutable, sunset: ?DateTimeImmutable} $policy
     */
    private static function announced(ResponseInterface $response, array $policy): ResponseInterface
    {
        $response = $response->withHeader('Deprecation', '@' . $policy['deprecation']->getTimestamp());
        $sunset = $policy['sunset'];

        return $sunset === null ? $response : $response->withHeader('Sunset', self::httpDate($sunset));
    }

    private static function httpDate(DateTimeImmutable $date): string
    {
        return $date->setTimezone(new DateTimeZone('UTC'))->format(self::HTTP_DATE);
    }

    /**
     * @return array<array-key, mixed>
     *
     * @throws InvalidArgumentException when the versions are not a list of entries
     */
    private static function entries(mixed $deprecated): array
    {
        return $deprecated === null || is_array($deprecated) ? (array) $deprecated : throw self::invalid();
    }

    /**
     * @throws InvalidArgumentException when the entry is not a version with its dates
     */
    private function deprecateEntry(int|string $version, mixed $entry): void
    {
        $dates = is_int($version) ? self::datesOf($entry) : null;

        if ($dates === null) {
            throw self::invalid();
        }

        $this->deprecate($version, $dates['deprecation'], $dates['sunset']);
    }

    /**
     * @param array<array-key, mixed> $entry
     *
     * @return ?array{deprecation: DateTimeImmutable, sunset: ?DateTimeImmutable}
     */
    private static function datesIn(array $entry): ?array
    {
        $deprecation = Date::parse($entry['deprecation'] ?? null);

        return $deprecation === null ? null : self::withSunset($deprecation, $entry);
    }

    /**
     * @param array<array-key, mixed> $entry
     *
     * @return ?array{deprecation: DateTimeImmutable, sunset: ?DateTimeImmutable}
     */
    private static function withSunset(DateTimeImmutable $deprecation, array $entry): ?array
    {
        $sunset = $entry['sunset'] ?? null;

        return $sunset === null
            ? ['deprecation' => $deprecation, 'sunset' => null]
            : self::notBefore($deprecation, Date::parse($sunset));
    }

    /**
     * @return ?array{deprecation: DateTimeImmutable, sunset: DateTimeImmutable}
     */
    private static function notBefore(DateTimeImmutable $deprecation, ?DateTimeImmutable $sunset): ?array
    {
        return $sunset !== null && $sunset >= $deprecation
            ? ['deprecation' => $deprecation, 'sunset' => $sunset]
            : null;
    }

    private static function invalid(): InvalidArgumentException
    {
        return new InvalidArgumentException(self::INVALID);
    }
}
