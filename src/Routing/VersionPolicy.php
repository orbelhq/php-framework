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
        if ($deprecated !== null && !is_array($deprecated)) {
            throw self::invalid();
        }

        foreach ($deprecated ?? [] as $version => $dates) {
            $this->deprecateEntry($version, $dates);
        }
    }

    /**
     * Adds the `/v{n}` prefix from the `Accept-Version` header when the path has none.
     */
    public function resolve(ServerRequestInterface $request): ServerRequestInterface
    {
        $uri = $request->getUri();

        if ($this->isVersioned($uri->getPath())) {
            return $request;
        }

        $header = $request->getHeaderLine('Accept-Version');
        $version = ltrim($header, 'v');

        if ($version === '' || !ctype_digit($version)) {
            return $request;
        }

        return $request->withUri($uri->withPath('/v' . (int) $version . '/' . ltrim($uri->getPath(), '/')));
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
        $policy = $version === null ? null : ($this->deprecated[$version] ?? null);

        if ($policy === null) {
            return $response;
        }

        $response = $response->withHeader('Deprecation', '@' . $policy['deprecation']->getTimestamp());

        if ($policy['sunset'] !== null) {
            $sunset = $policy['sunset']->setTimezone(new DateTimeZone('UTC'))->format(self::HTTP_DATE);
            $response = $response->withHeader('Sunset', $sunset);
        }

        return $response;
    }

    /**
     * @throws InvalidArgumentException when the entry is not a version with its dates
     */
    private function deprecateEntry(int|string $version, mixed $dates): void
    {
        if (!is_int($version) || !is_array($dates)) {
            throw self::invalid();
        }

        $deprecation = Date::parse($dates['deprecation'] ?? null) ?? throw self::invalid();
        $sunset = $dates['sunset'] ?? null;
        $sunset = $sunset === null ? null : Date::parse($sunset) ?? throw self::invalid();

        if ($sunset !== null && $sunset < $deprecation) {
            throw self::invalid();
        }

        $this->deprecate($version, $deprecation, $sunset);
    }

    private static function invalid(): InvalidArgumentException
    {
        return new InvalidArgumentException(self::INVALID);
    }
}
