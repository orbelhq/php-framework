<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Foundation;

use InvalidArgumentException;
use LogicException;
use Orbel\Cache\Counter;
use Orbel\Routing\Route;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\Api;
use Orbel\Tests\Fixtures\ArrayCounter;
use PHPUnit\Framework\TestCase;

final class ApplicationTest extends TestCase
{
    public function testACounterSetAfterTheLimitThatUsesItIsRefused(): void
    {
        $app = Api::with()->throttle(60, 60);

        $this->expectExceptionObject(new LogicException(
            Counter::class . ' is in use: set it before, in bootstrap/ or first in a test.',
        ));
        $app->services([Counter::class => new ArrayCounter()]);
    }

    public function testAThrottleLimitsEveryRoute(): void
    {
        $app = Api::with();
        $app->services([Counter::class => new ArrayCounter()]);
        $app->throttle(1, 60)->routes([Route::put('/a', static fn(): null => null)]);
        $client = new TestClient($app);

        $client->put('/a')->assertNoContent();
        $client->put('/a')->assertStatus(429);
        $client->get('/health')->assertOk();
    }

    public function testASessionThatNeverEndsStopsTheStart(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('SESSION_LIFETIME must be 1 or more, not 0.'));

        Api::with(['SESSION_LIFETIME' => '0']);
    }

    public function testAVersionIsServedOnce(): void
    {
        $this->expectException(LogicException::class);

        Api::with()->version(1)->version(1);
    }
}
