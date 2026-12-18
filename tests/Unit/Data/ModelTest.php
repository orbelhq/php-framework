<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use DateTimeImmutable;
use Orbel\Data\ModelException;
use Orbel\Http\Json;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ModelTest extends TestCase
{
    #[Test]
    public function itBuildsAModelFromSnakeCaseKeysAndCastsValues(): void
    {
        $post = Post::from(['id' => 1, 'title' => 'Hello', 'status' => 'published', 'published_at' => '2026-12-18T10:00:00+00:00']);

        self::assertSame('Hello', $post->title);
        self::assertSame(Status::Published, $post->status);
        self::assertEquals(new DateTimeImmutable('2026-12-18T10:00:00+00:00'), $post->publishedAt);
    }

    #[Test]
    public function itUsesDefaultsAndIgnoresUnknownKeys(): void
    {
        $post = Post::from(['id' => 2, 'title' => 'Draft', 'extra' => true]);

        self::assertSame(Status::Draft, $post->status);
        self::assertNull($post->publishedAt);
    }

    #[Test]
    public function itCopiesAModelWithChanges(): void
    {
        $post = Post::from(['id' => 3, 'title' => 'Old']);

        self::assertSame('New', $post->with(['title' => 'New'])->title);
        self::assertSame('Old', $post->title);
    }

    #[Test]
    public function itRendersSnakeCaseJson(): void
    {
        $post = Post::from(['id' => 4, 'title' => 'Hi', 'status' => 'published', 'published_at' => '2026-12-18T10:00:00+00:00']);

        self::assertSame(
            '{"data":{"id":4,"title":"Hi","status":"published","published_at":"2026-12-18T10:00:00+00:00"}}',
            (string) Json::ok($post)->getBody(),
        );
    }

    #[Test]
    public function itRejectsAMissingField(): void
    {
        $this->expectException(ModelException::class);
        $this->expectExceptionMessage('needs the field "title"');

        Post::from(['id' => 5]);
    }

    #[Test]
    public function itRejectsAWrongType(): void
    {
        $this->expectException(ModelException::class);

        Post::from(['id' => 'six', 'title' => 'Bad']);
    }
}
