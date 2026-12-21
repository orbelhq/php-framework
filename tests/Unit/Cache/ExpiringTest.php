<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Cache;

use DateInterval;
use Orbel\Cache\Expiring;
use PHPUnit\Framework\TestCase;

final class ExpiringTest extends TestCase
{
    public function testAValueExpiresAtItsExpiryTimeOrNever(): void
    {
        self::assertFalse(new Expiring('value', 0)->expired());
        self::assertFalse(new Expiring('value', time() + 60)->expired());
        self::assertTrue(new Expiring('value', time())->expired());
    }

    public function testAValueLastsItsTimeToLive(): void
    {
        $before = time();

        self::assertSame(0, Expiring::lasting('value', null)->expires);
        self::assertSame(1, Expiring::lasting('value', -$before)->expires);
        self::assertTrue(Expiring::lasting('value', 0)->expired());
        self::assertGreaterThanOrEqual($before + 90, Expiring::lasting('value', new DateInterval('PT90S'))->expires);
        self::assertSame(PHP_INT_MAX, Expiring::lasting('value', PHP_INT_MAX)->expires);
    }
}
