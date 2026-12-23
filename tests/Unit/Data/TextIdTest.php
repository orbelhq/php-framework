<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use LogicException;
use Orbel\Database\Database;
use Orbel\Tests\Contracts\TextIdContract;
use Override;

final class TextIdTest extends TextIdContract
{
    #[Override]
    protected static function open(): Database
    {
        return Database::open('sqlite::memory:', '');
    }

    public function testATextIsBoundAndNeverWrittenInTheStatement(): void
    {
        $attack = "' OR '1' = '1";
        $this->createTickets();

        self::assertSame([], $this->tickets->findMany([$attack, '1) OR (1 = 1']));
        self::assertNull($this->tickets->first(['id' => $attack]));
    }

    public function testATicketWithoutItsIdIsAFaultOfTheCode(): void
    {
        $this->expectExceptionObject(new LogicException(
            "The id of tickets is a text, which the table does not number: give it, create(['id' => ...]).",
        ));

        $this->tickets->create(['code' => 'A']);
    }
}
