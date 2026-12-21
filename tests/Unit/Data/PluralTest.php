<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Orbel\Data\Plural;
use Orbel\Data\Storage;
use Orbel\Filesystem\Folders;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PluralTest extends TestCase
{
    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/orbel-plural-' . bin2hex(random_bytes(4));
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->directory);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function words(): array
    {
        return [
            'user' => ['User', 'Users'],
            'category' => ['Category', 'Categories'],
            'key' => ['key', 'keys'],
            'address' => ['Address', 'Addresses'],
            'box' => ['box', 'boxes'],
            'quiz' => ['quiz', 'quizes'],
            'match' => ['match', 'matches'],
            'wish' => ['wish', 'wishes'],
            'bus' => ['bus', 'buses'],
            'status' => ['status', 'statuses'],
            'note' => ['note', 'notes'],
            'price' => ['price', 'prices'],
            'order item' => ['order_item', 'order_items'],
        ];
    }

    #[DataProvider('words')]
    public function testAWordAndItsPluralGoBothWays(string $word, string $plural): void
    {
        self::assertSame($plural, Plural::of($word));
        self::assertSame($word, Plural::singular($plural));
    }

    public function testAModelGivesItsTableInSnakeCaseAndItsRouteInKebabCase(): void
    {
        self::assertSame('order_items', Plural::table('OrderItem'));
        self::assertSame('order-items', Plural::route('OrderItem'));
        self::assertSame('categories', Plural::table('Category'));
        self::assertSame('api_keys', Plural::table('APIKey'));
        self::assertSame('html-pages', Plural::route('HTMLPage'));
        self::assertSame('user2_tokens', Plural::table('User2Token'));
    }

    public function testTheWordsOfANameKeepAnAcronymWhole(): void
    {
        self::assertSame('api key', Plural::words('APIKey', ' '));
        self::assertSame('send-html-report', Plural::words('SendHTMLReport', '-'));
        self::assertSame('lamp', Plural::words('Lamp', '_'));
    }

    public function testAWordWithoutAnSIsAlreadySingular(): void
    {
        self::assertSame('data', Plural::singular('data'));
    }

    public function testTheRepositoryOfACategoryStoresItInCategories(): void
    {
        $path = $this->directory;
        new CategoryRepository(new Storage($path))->create(['name' => 'Jazz']);

        self::assertFileExists($path . '/data/categories.json');
    }
}
