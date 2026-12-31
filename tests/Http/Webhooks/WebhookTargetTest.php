<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Webhooks;

use InvalidArgumentException;
use Orbel\Http\Webhooks\WebhookTarget;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class WebhookTargetTest extends TestCase
{
    private const string TOO_LONG = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'
        . 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb'
        . 'cccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccc'
        . 'dddddddddddddddddddddddddddddddddddddddddddddddddddddddddddddddd';

    public function testStartsWithItsFirstSecret(): void
    {
        self::assertSame(1, new WebhookTarget(str_repeat('é', 255), 'https://shop.example.com')->secretNumber);
    }

    #[TestWith(['', 1], 'no identifier')]
    #[TestWith([self::TOO_LONG, 1], 'an identifier that is too long')]
    #[TestWith(['t1', 0], 'no secret')]
    public function testRefusesWhatCannotBeSent(string $id, int $secretNumber): void
    {
        $this->expectException(InvalidArgumentException::class);

        new WebhookTarget($id, 'https://shop.example.com', $secretNumber);
    }
}
