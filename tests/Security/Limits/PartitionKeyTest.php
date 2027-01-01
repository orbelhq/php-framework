<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\Limits;

use DateTimeImmutable;
use Orbel\Application\Caller;
use Orbel\Security\Limits\PartitionKey;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class PartitionKeyTest extends TestCase
{
    public function testSeparatesTheUsersOfOneAddress(): void
    {
        $now = new DateTimeImmutable();

        self::assertSame('user:ada', PartitionKey::caller(new Caller($now, 'ada', '203.0.113.7')));
        self::assertSame('ip:203.0.113.7', PartitionKey::caller(new Caller($now, '', '203.0.113.7')));
    }

    #[TestDox('Counts $address with $other')]
    #[TestWith(['2001:db8:1:2:aaaa::1', '2001:db8:1:2:bbbb::9'], 'two machines of a home')]
    #[TestWith(['::ffff:203.0.113.7', '203.0.113.7'], 'an IPv4 address written in IPv6')]
    public function testCountsTogether(string $address, string $other): void
    {
        self::assertSame(PartitionKey::ip($address), PartitionKey::ip($other));
    }

    #[TestDox('Does not count $address with $other')]
    #[TestWith(['2001:db8:1:2::1', '2001:db8:1:3::1'], 'two homes')]
    #[TestWith(['::ffff:203.0.113.7', '::ffff:203.0.113.8'], 'two IPv4 addresses written in IPv6')]
    #[TestWith(['203.0.113.7', '203.0.113.8'], 'two IPv4 addresses')]
    public function testCountsApart(string $address, string $other): void
    {
        self::assertNotSame(PartitionKey::ip($address), PartitionKey::ip($other));
    }

    #[TestDox('Counts "$text" with "$other"')]
    #[TestWith(['+33 6-12.34 (56) 78', '+33612345678'], 'a phone number')]
    #[TestWith(['0033612345678', '+33612345678'], 'a phone number with 00')]
    #[TestWith(['+33 (0)6 12 34 56 78', '+33612345678'], 'a phone number with the 0 of its country')]
    #[TestWith(['0033 (0)6 12 34 56 78', '+33612345678'], 'a phone number with both')]
    #[TestWith(['(+33) 6/12.34.56 (78)', '+33612345678'], 'a phone number with other signs')]
    #[TestWith(["\u{202a}+3361234\u{200b}5678\u{202c}", '+33612345678'], 'a phone number with invisible signs')]
    #[TestWith(['12-34-567', '1234567'], 'the shortest phone number')]
    #[TestWith(['+٣٣ ٦ ١٢ ٣٤ ٥٦ ٧٨', '+33612345678'], 'a phone number in Arabic digits')]
    #[TestWith(['＋３３（０）６１２３４５６７８', '+33612345678'], 'a phone number in wide signs')]
    #[TestWith(['06 12 34 56 78', '0612345678'], 'a phone number without its country')]
    #[TestWith([' Éva@Example.com', 'éva@example.com'], 'an email')]
    public function testCountsTwoWritingsTogether(string $text, string $other): void
    {
        self::assertSame(PartitionKey::field($text), PartitionKey::field($other));
    }

    #[TestDox('Does not count "$text" with "$other"')]
    #[TestWith(['0612345678', '+33612345678'], 'a number with and without its country')]
    #[TestWith(['+٣٣٦١٢٣٤٥٦٧٨', '+٤٤٧٧٠٠٩٠٠١٢٣'], 'two numbers in Arabic digits')]
    #[TestWith(['12.3456', '123456'], 'two numbers too short for a phone')]
    #[TestWith(['(0)6 12 34 56 78', '612345678'], 'a number without its country, and its 0')]
    #[TestWith(['!!!', '???'], 'two signs')]
    #[TestWith(['ann.b@example.com', 'annb@example.com'], 'two emails')]
    public function testCountsTwoValuesApart(string $text, string $other): void
    {
        self::assertNotSame(PartitionKey::field($text), PartitionKey::field($other));
    }
}
