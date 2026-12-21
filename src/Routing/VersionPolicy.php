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
        return preg_match('#^/v[0-9]+(/|\z)#', $path) === 1;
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
    private function deprecateEntry(int|string $version, mixed $dates): void
    {
        if (!is_int($version) || !is_array($dates)) {
            throw self::invalid();
        }

        $this->deprecateDates($version, $dates);
    }

    /**
     * @param array<array-key, mixed> $dates
     */
    private function deprecateDates(int $version, array $dates): void
    {
        $deprecation = self::date($dates['deprecation'] ?? null);

        $this->deprecate($version, $deprecation, self::sunset($dates['sunset'] ?? null, $deprecation));
    }

    private static function sunset(mixed $value, DateTimeImmutable $deprecation): ?DateTimeImmutable
    {
        return $value === null ? null : self::notBefore(self::date($value), $deprecation);
    }

    private static function notBefore(DateTimeImmutable $sunset, DateTimeImmutable $deprecation): DateTimeImmutable
    {
        return $sunset < $deprecation ? throw self::invalid() : $sunset;
    }

    private static function date(mixed $value): DateTimeImmutable
    {
        return Date::parse($value) ?? throw self::invalid();
    }

    private static function invalid(): InvalidArgumentException
    {
        return new InvalidArgumentException(self::INVALID);
    }
}
