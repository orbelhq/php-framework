<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\OpenApi;

use Orbel\Http\OpenApi\SecuritySchemes;
use Orbel\Routing\Route;
use Orbel\Routing\RouteCollector;
use Orbel\Security\ApiKeys\ApiKeys;
use Orbel\Security\ApiKeys\SignedRequests;
use Orbel\Tests\Routing\Library\BookQueries;
use PHPUnit\Framework\TestCase;

final class SecuritySchemesTest extends TestCase
{
    public function testAsksNothingOnAPublicAddress(): void
    {
        $schemes = new SecuritySchemes();

        self::assertSame([], $schemes->of(self::loans()->public()));
        self::assertSame([], $schemes->used());
    }

    public function testAsksASessionByDefault(): void
    {
        $schemes = new SecuritySchemes();

        self::assertSame([['session' => []]], $schemes->of(self::loans()));
        self::assertSame(['session'], array_keys($schemes->used()));
        self::assertSame('bearer', $schemes->used()['session']['scheme'] ?? null);
    }

    public function testAcceptsAKeyInstead(): void
    {
        $schemes = new SecuritySchemes();

        self::assertSame([['session' => []], ['apiKey' => []]], $schemes->of(self::loans()->accepts(ApiKeys::class)));
        self::assertSame(['session', 'apiKey'], array_keys($schemes->used()));
    }

    public function testAcceptsASignatureInstead(): void
    {
        $schemes = new SecuritySchemes();
        $loans = self::loans()->accepts(SignedRequests::class);

        self::assertSame([['session' => []], ['signature' => []]], $schemes->of($loans));
        self::assertSame(['session', 'signature'], array_keys($schemes->used()));
        self::assertStringContainsString(
            '@method, @authority, @path, @query',
            $schemes->used()['signature']['description'] ?? '',
        );
    }

    private static function loans(): Route
    {
        $file = static fn(): Route => Route::get('/v1/loans', BookQueries::class, 'listLoans');

        return RouteCollector::in($file, 'The test')->routes[0] ?? self::fail('No route.');
    }
}
