<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Orbel\Container\Container;
use Orbel\Data\ModelException;
use Orbel\Data\Storage;
use Orbel\Http\Page;
use Orbel\Tests\Unit\Database\Status;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RepositoryTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/orbel-storage-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        if (is_file($this->path . '/data/posts.json')) {
            unlink($this->path . '/data/posts.json');
            rmdir($this->path . '/data');
            rmdir($this->path);
        }
    }

    #[Test]
    public function theContainerBuildsARepositoryThatStoresModels(): void
    {
        $container = new Container();
        $container->instance(Storage::class, new Storage($this->path));
        $posts = $container->make(PostRepository::class);

        $created = $posts->create(['title' => 'Hello']);

        self::assertEquals(new Post(1, 'Hello'), $created);
        self::assertEquals($created, $posts->find(1));
        self::assertFileExists($this->path . '/data/posts.json');
        self::assertEquals(new Post(1, 'Hi'), $posts->update(1, ['title' => 'Hi']));
        self::assertNull($posts->update(2, ['title' => 'Hi']));
        self::assertTrue($posts->delete(1));
        self::assertNull($posts->find(1));
    }

    #[Test]
    public function aRowWithoutARequiredFieldIsRejected(): void
    {
        $this->expectException(ModelException::class);
        $this->expectExceptionMessage('needs the field "title"');

        (new PostRepository(new Storage($this->path)))->create(['published' => true]);
    }

    #[Test]
    public function storedValuesAreConvertedToTheTypesOfTheModel(): void
    {
        $products = new ProductRepository(new Storage($this->path));
        $product = $products->create([
            'name' => 'Lamp',
            'available' => true,
            'status' => 'published',
            'tags' => '["light"]',
            'createdAt' => '2026-12-19',
        ]);

        self::assertSame(Status::Published, $product->status);
        self::assertSame(['light'], $product->tags);
        self::assertSame('2026-12-19', $product->createdAt->format('Y-m-d'));
    }

    #[Test]
    public function aRowWithAWrongTypeIsRejected(): void
    {
        $this->expectException(ModelException::class);

        (new PostRepository(new Storage($this->path)))->create(['title' => ['not', 'a', 'string']]);
    }

    #[Test]
    public function itReturnsOnePageOfModelsWithTheTotal(): void
    {
        $posts = new PostRepository(new Storage($this->path));

        foreach (['One', 'Two', 'Three'] as $title) {
            $posts->create(['title' => $title]);
        }

        $page = $posts->paginate(new Page(2, 2));

        self::assertEquals([new Post(3, 'Three')], $page->items);
        self::assertSame(['page' => 2, 'per_page' => 2, 'total' => 3, 'last_page' => 2], $page->meta());
    }
}
