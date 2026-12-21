<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Cache;

use DateInterval;
use Orbel\Cache\Entry;
use PHPUnit\Framework\TestCase;

final class EntryTest extends TestCase
{
    /** A date that `unserialize()` refuses with an `Error`, as a class changed by a deploy would. */
    public const string UNSERIALIZABLE = 'O:17:"DateTimeImmutable":1:{s:4:"date";i:5;}';

    public function testAnEncodedEntryDecodesToTheSameEntry(): void
    {
        $entry = Entry::decode(new Entry('name', ['a' => 1], 0)->encode());

        self::assertEquals(new Entry('name', ['a' => 1], 0), $entry);
    }

    public function testADamagedEntryIsNoEntry(): void
    {
        $contents = new Entry('name', 'value', 0)->encode();

        self::assertNull(Entry::decode($contents . ' '));
    }

    public function testAnotherSerializedValueIsNoEntry(): void
    {
        $serialized = serialize(['name', 'value']);

        self::assertNull(Entry::decode(hash('xxh128', $serialized) . $serialized));
    }

    public function testAValueThatCannotBeUnserializedIsNoEntry(): void
    {
        $serialized = self::UNSERIALIZABLE;

        self::assertNull(Entry::decode(hash('xxh128', $serialized) . $serialized));
    }

    public function testAnEntryExpiresAtItsExpiryTimeOrNever(): void
    {
        self::assertFalse(new Entry('name', 'value', 0)->expired());
        self::assertFalse(new Entry('name', 'value', time() + 60)->expired());
        self::assertTrue(new Entry('name', 'value', time())->expired());
    }

    public function testAnEntryLastsItsTimeToLive(): void
    {
        $before = time();

        self::assertSame(0, Entry::lasting('name', 'value', null)->expires);
        self::assertSame(1, Entry::lasting('name', 'value', -$before)->expires);
        self::assertTrue(Entry::lasting('name', 'value', 0)->expired());
        $interval = Entry::lasting('name', 'value', new DateInterval('PT90S'));
        self::assertGreaterThanOrEqual($before + 90, $interval->expires);
        self::assertSame(PHP_INT_MAX, Entry::lasting('name', 'value', PHP_INT_MAX)->expires);
    }
}
