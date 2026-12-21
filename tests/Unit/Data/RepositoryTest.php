<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Closure;
use Orbel\Container\Container;
use Orbel\Data\Model;
use Orbel\Data\ModelException;
use Orbel\Data\Storage;
use Orbel\Filesystem\Folders;
use Orbel\Http\HttpException;
use Orbel\Http\Page;
use Orbel\Tests\Unit\Database\Status;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RepositoryTest extends TestCase
{
    private string $path;

    #[Override]
    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/orbel-storage-' . bin2hex(random_bytes(4));
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->path);
    }

    #[Test]
    public function theContainerBuildsARepositoryThatStoresModels(): void
    {
        $container = new Container();
        $container->instance(Storage::class, new Storage($this->path));
        $posts = $container->make(PostRepository::class);

        $created = $posts->create(['title' => 'Hello']);

        self::assertEquals(self::post(1, 'Hello'), $created);
        self::assertEquals($created, $posts->find(1));
        self::assertFileExists($this->path . '/data/posts.json');
        self::assertEquals($created, $posts->get(1));
    }

    #[Test]
    public function aRepositoryUpdatesAndDeletesModels(): void
    {
        $posts = new PostRepository(new Storage($this->path));
        $posts->create(['title' => 'Hello']);

        self::assertEquals(self::post(1, 'Hi'), $posts->update(1, ['title' => 'Hi']));
        $posts->delete(1);
        self::assertNull($posts->find(1));
    }

    /**
     * @return iterable<string, array{Closure(PostRepository): mixed}>
     */
    public static function actionsOnAMissingId(): iterable
    {
        yield 'get' => [static fn(PostRepository $posts): Post => $posts->get(7)];

        yield 'update' => [static fn(PostRepository $posts): Post => $posts->update(7, ['title' => 'Hi'])];

        yield 'delete' => [static fn(PostRepository $posts): null => $posts->delete(7)];
    }

    /**
     * @param Closure(PostRepository): mixed $action
     */
    #[Test]
    #[DataProvider('actionsOnAMissingId')]
    public function aMissingIdAnswers404(Closure $action): void
    {
        try {
            $action(new PostRepository(new Storage($this->path)));
            self::fail('No exception was thrown.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->status);
            self::assertSame('Post 7 does not exist.', $exception->getMessage());
        }
    }

    #[Test]
    public function aRowWithoutARequiredFieldIsRejected(): void
    {
        $this->expectException(ModelException::class);
        $this->expectExceptionMessage('needs the field "title"');

        new PostRepository(new Storage($this->path))->create(['published' => true]);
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

        new PostRepository(new Storage($this->path))->create(['title' => ['not', 'a', 'string']]);
    }

    #[Test]
    public function itReturnsOnePageOfModelsWithTheTotal(): void
    {
        $posts = new PostRepository(new Storage($this->path));

        foreach (['One', 'Two', 'Three'] as $title) {
            $posts->create(['title' => $title]);
        }

        $page = $posts->paginate(new Page(2, 2));

        self::assertEquals([self::post(3, 'Three')], $page->records);
        self::assertSame(['page' => 2, 'per_page' => 2, 'total' => 3, 'last_page' => 2], $page->pages->meta());
    }

    #[Test]
    public function itFiltersAndSortsModels(): void
    {
        $published = $this->threePosts()->paginate(new Page(), ['published' => true, 'sort' => '-title']);

        self::assertEquals([self::post(3, 'Three', true), self::post(1, 'One', true)], $published->records);
        self::assertSame(2, $published->pages->total);
    }

    #[Test]
    public function itFindsTheFirstModelAndSeveralModels(): void
    {
        $posts = $this->threePosts();

        self::assertEquals(self::post(2, 'Two'), $posts->first(['title' => 'Two']));
        self::assertNull($posts->first(['title' => 'Four']));
        self::assertEquals(
            [1 => self::post(1, 'One', true), 3 => self::post(3, 'Three', true)],
            $posts->findMany([3, 1, 9, 1]),
        );
    }

    /**
     * Posts 1 and 3 are published, post 2 is not.
     */
    private function threePosts(): PostRepository
    {
        $posts = new PostRepository(new Storage($this->path));
        $posts->create(['title' => 'One', 'published' => true]);
        $posts->create(['title' => 'Two']);
        $posts->create(['title' => 'Three', 'published' => true]);

        return $posts;
    }

    private static function post(int $id, string $title, ?bool $published = null): Post
    {
        return Model::make(Post::class, ['id' => $id, 'title' => $title, 'published' => $published]);
    }
}
