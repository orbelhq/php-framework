<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Cache;

use Orbel\Cache\Entry;
use Orbel\Cache\Expiring;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use stdClass;

final class EntryTest extends TestCase
{
    /** A date that `unserialize()` refuses with an `Error`, as a class changed by a deploy would. */
    public const string UNSERIALIZABLE = 'O:17:"DateTimeImmutable":1:{s:4:"date";i:5;}';

    public function testAnEncodedEntryDecodesToTheSameEntry(): void
    {
        $entry = new Entry('name', new Expiring(['a' => 1], 0));

        self::assertEquals($entry, Entry::decode($entry->encode()));
    }

    public function testADamagedEntryIsNoEntry(): void
    {
        $contents = new Entry('name', new Expiring('value', 0))->encode();

        self::assertNull(Entry::decode($contents . ' '));
    }

    /**
     * @param array<mixed>|object $stored
     */
    #[TestWith([['name', 'value']])]
    #[TestWith([['name', 'value', 0, 'more']])]
    #[TestWith([[1 => 'name', 2 => 'value', 3 => 0]])]
    #[TestWith([[7, 'value', 0]])]
    #[TestWith([['name', 'value', '0']])]
    #[TestWith([new stdClass()])]
    public function testAnythingButAKeyAValueAndAnExpiryIsNoEntry(array|object $stored): void
    {
        $serialized = serialize($stored);

        self::assertNull(Entry::decode(hash('xxh128', $serialized) . $serialized));
    }

    public function testAValueThatCannotBeUnserializedIsNoEntry(): void
    {
        $serialized = self::UNSERIALIZABLE;

        self::assertNull(Entry::decode(hash('xxh128', $serialized) . $serialized));
    }

    public function testAnEntryExpiresWithItsValue(): void
    {
        self::assertFalse(new Entry('name', new Expiring('value', 0))->expired());
        self::assertTrue(new Entry('name', new Expiring('value', time()))->expired());
    }

    public function testAnEntryLastsItsTimeToLive(): void
    {
        $entry = Entry::lasting('name', 'value', 60);

        self::assertSame(['name', 'value'], [$entry->key, $entry->stored->value]);
        self::assertGreaterThanOrEqual(time() + 59, $entry->stored->expires);
    }
}
