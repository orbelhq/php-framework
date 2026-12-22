<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Closure;
use LogicException;
use Orbel\Data\Model;
use Orbel\Data\ModelException;
use Orbel\Data\Storage;
use Orbel\Database\Database;
use Orbel\Filesystem\Folders;
use Orbel\Http\HttpException;
use Orbel\Tests\Fixtures\QueryLog;
use Override;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Repository::change() applies a rule of the model to its stored state, on a JSON file and on SQL alike.
 */
final class RepositoryChangeTest extends TestCase
{
    private string $path;

    #[Override]
    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/orbel-change-' . bin2hex(random_bytes(4));
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->path);
    }

    /**
     * @return iterable<string, array{Closure(string): Storage}>
     */
    public static function storages(): iterable
    {
        yield 'a JSON file' => [static fn(string $path): Storage => new Storage($path)];

        yield 'SQL' => [static fn(string $path): Storage => new Storage($path, self::database(...))];
    }

    /**
     * @param Closure(string): Storage $storage
     */
    #[Test]
    #[DataProvider('storages')]
    public function aChangeStoresTheModelThatTheFunctionReturns(Closure $storage): void
    {
        $posts = $this->posts($storage);

        $changed = $posts->change(1, self::retitled('Hi'));

        self::assertEquals(self::post('Hi'), $changed);
        self::assertEquals($changed, $posts->get(1));
    }

    #[Test]
    public function aModelChangedInPlaceIsStored(): void
    {
        $drafts = new DraftRepository(new Storage($this->path));
        $drafts->create(['title' => 'Hello']);
        $retitle = static function (Draft $draft): Draft {
            $draft->title = 'Hi';

            return $draft;
        };

        $drafts->change(1, $retitle);

        self::assertSame('Hi', $drafts->get(1)->title);
    }

    /**
     * @param Closure(string): Storage $storage
     */
    #[Test]
    #[DataProvider('storages')]
    public function anUnknownIdAnswers404WithoutCallingTheFunction(Closure $storage): void
    {
        $refuse = static fn(Post $post): Post => throw new LogicException('The function was called.');

        try {
            $this->posts($storage)->change(7, $refuse);
            self::fail('An unknown id was changed.');
        } catch (HttpException $error) {
            self::assertSame([404, 'Post 7 does not exist.'], [$error->status, $error->getMessage()]);
        }
    }

    /**
     * @param Closure(string): Storage $storage
     */
    #[Test]
    #[DataProvider('storages')]
    public function aRefusalOfTheModelPassesAndWritesNothing(Closure $storage): void
    {
        $posts = $this->posts($storage);
        $refuse = static fn(Post $post): Post => throw new LogicException('Already published.');

        try {
            $posts->change(1, $refuse);
            self::fail('The refusal was lost.');
        } catch (LogicException $error) {
            self::assertSame('Already published.', $error->getMessage());
        }

        self::assertEquals(self::post('Hello'), $posts->get(1));
    }

    /**
     * @param Closure(string): Storage $storage
     */
    #[Test]
    #[DataProvider('storages')]
    public function aModelOfAnotherIdIsRefusedAndWritesNothing(Closure $storage): void
    {
        $posts = $this->posts($storage);
        $other = static fn(Post $post): Post => Model::make(Post::class, ['id' => 2, 'title' => 'Other']);

        try {
            $posts->change(1, $other);
            self::fail('The id was changed.');
        } catch (ModelException $error) {
            self::assertStringContainsString(Post::class . ' cannot change its id', $error->getMessage());
        }

        self::assertEquals(self::post('Hello'), $posts->get(1));
    }

    /**
     * @param Closure(string): Storage $storage
     */
    #[Test]
    #[DataProvider('storages')]
    public function aValueThatAnotherRowHoldsAlreadyAnswers409(Closure $storage): void
    {
        $posts = $this->posts(static fn(string $path): Storage => $storage($path)->unique(self::titles(...)));
        $posts->create(['title' => 'Taken']);

        try {
            $posts->change(1, self::retitled('Taken'));
            self::fail('A title held already was stored.');
        } catch (HttpException $error) {
            self::assertSame(409, $error->status);
        }

        self::assertEquals(self::post('Hello'), $posts->get(1));
    }

    #[Test]
    public function anUnchangedModelIsReadOnceAndNotWritten(): void
    {
        $log = new QueryLog();
        $db = new Database($log);
        $db->execute('CREATE TABLE posts (id INTEGER PRIMARY KEY, title TEXT NOT NULL)');
        $posts = new PostRepository(new Storage($this->path, static fn(): Database => $db));
        $posts->create(['title' => 'Hello']);
        $before = count($log->queries);

        self::assertEquals(self::post('Hello'), $posts->change(1, static fn(Post $post): Post => $post));
        self::assertSame(['SELECT * FROM posts WHERE id = ?'], array_slice($log->queries, $before));
    }

    /**
     * @param Closure(string): Storage $storage
     */
    private function posts(Closure $storage): PostRepository
    {
        $posts = new PostRepository($storage($this->path));
        $posts->create(['title' => 'Hello']);

        return $posts;
    }

    /**
     * @return Closure(Post): Post
     */
    private static function retitled(string $title): Closure
    {
        return static fn(Post $post): Post => Model::make(Post::class, ['title' => $title] + get_object_vars($post));
    }

    private static function post(string $title): Post
    {
        return Model::make(Post::class, ['id' => 1, 'title' => $title, 'published' => null]);
    }

    /**
     * @return list<string>
     */
    private static function titles(): array
    {
        return ['title'];
    }

    /**
     * A database of its own, whose titles are unique: the table has no column for the `published` field.
     */
    private static function database(): Database
    {
        $db = new Database(new PDO('sqlite::memory:'));
        $db->execute('CREATE TABLE posts (id INTEGER PRIMARY KEY, title TEXT NOT NULL UNIQUE)');

        return $db;
    }
}
