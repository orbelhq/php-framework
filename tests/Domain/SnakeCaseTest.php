<?php

declare(strict_types=1);

namespace Orbel\Tests\Domain;

use Orbel\Domain\SnakeCase;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SnakeCaseTest extends TestCase
{
    #[TestWith(['OrderAlreadyShipped', 'order_already_shipped'])]
    #[TestWith(['Badge', 'badge'])]
    #[TestWith(['PINCode', 'pin_code'])]
    #[TestWith(['Sms2Fa', 'sms2_fa'])]
    #[TestDox('$name gives $words')]
    public function testSeparatesTheWordsOfAName(string $name, string $words): void
    {
        self::assertSame($words, SnakeCase::of($name));
    }
}
