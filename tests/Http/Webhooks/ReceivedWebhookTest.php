<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Webhooks;

use Orbel\Http\Message\Problem;
use Orbel\Http\Webhooks\ReceivedWebhook;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ReceivedWebhookTest extends TestCase
{
    #[TestWith([null], 'none')]
    #[TestWith([''], 'empty')]
    #[TestWith([7], 'not a text')]
    public function testRefusesAMessageWithoutANumber(mixed $id): void
    {
        try {
            new ReceivedWebhook($id, 'order.paid', []);
            self::fail('It is accepted.');
        } catch (Problem $refusal) {
            self::assertSame(['id'], $refusal->knownWrongFields());
        }
    }

    #[TestWith([null], 'none')]
    #[TestWith([5], 'not a text')]
    public function testGivesNoTypeToAMessageThatNamesNone(mixed $type): void
    {
        self::assertSame('', new ReceivedWebhook('msg_1', $type, [])->type);
    }
}
