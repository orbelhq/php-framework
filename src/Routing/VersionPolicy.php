<?php

declare(strict_types=1);

namespace Orbel\Routing;

use DateTimeImmutable;
use DateTimeZone;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Resolves the requested API version and announces deprecated versions (RFC 9745, RFC 8594).
 */
final class VersionPolicy
{
    private const string HTTP_DATE = 'D, d M Y H:i:s \\G\\M\\T';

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
     * `'deprecated' => [1 => ['deprecation' => '2026-12-19', 'sunset' => '2027-07-01']]`.
     */
    public function deprecateFromConfig(mixed $deprecated): void
    {
        foreach (is_array($deprecated) ? $deprecated : [] as $version => $dates) {
            $deprecation = is_array($dates) ? $dates['deprecation'] ?? null : null;
            $sunset = is_array($dates) ? $dates['sunset'] ?? null : null;

            if (is_int($version) && is_string($deprecation)) {
                $sunsetDate = is_string($sunset) ? new DateTimeImmutable($sunset) : null;
                $this->deprecate($version, new DateTimeImmutable($deprecation), $sunsetDate);
            }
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
}
