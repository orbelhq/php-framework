<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Webhooks;

use Closure;
use LogicException;
use Orbel\Http\Webhooks\Webhook;
use Orbel\Tests\Http\Server\Site;
use Orbel\Tests\Routing\Depot\AddCrate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

final class WebhookTest extends TestCase
{
    #[DataProvider('wrongWebhooks')]
    public function testRefusesAWrongWebhookAtTheStart(string $rule, Closure $routes): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("({$rule})");

        new Site($routes, settings: ['SECRET' => 'whsec_' . base64_encode('key')]);
    }

    /** @return iterable<string, array{string, Closure(): Webhook}> */
    public static function wrongWebhooks(): iterable
    {
        yield 'no type' => ['B14', static fn(): Webhook => self::receive('/v1/webhooks/crates')];
        yield 'a type twice' => ['B16', static fn(): Webhook => self::receive('/v1/webhooks/crates')
            ->on('crate.sent', AddCrate::class)
            ->on('crate.sent', AddCrate::class)];
        yield 'a value in the address' => ['B14', static fn(): Webhook => self::receive('/v1/shops/{shopId}/webhooks')
            ->on('crate.sent', AddCrate::class)];
        yield 'an address without a version' => ['H1', static fn(): Webhook => self::receive('/webhooks')
            ->on('crate.sent', AddCrate::class)];
        yield 'an action that does nothing' => ['E1', static fn(): Webhook => self::receive('/v1/webhooks/crates')
            ->on('crate.sent', stdClass::class)];
    }

    private static function receive(string $path): Webhook
    {
        return Webhook::receive($path, 'SECRET');
    }
}
