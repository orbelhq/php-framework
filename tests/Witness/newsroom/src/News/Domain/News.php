<?php

declare(strict_types=1);

namespace Newsroom\News\Domain;

use Newsroom\News\Domain\Events\NewsPublished;
use Orbel\Domain\AggregateRoot;

final class News extends AggregateRoot
{
    private function __construct(public readonly NewsId $id) {}

    public static function publish(NewsId $id, string $readerId): self
    {
        $news = new self($id);
        $news->record(new NewsPublished($news->id, $readerId));

        return $news;
    }
}
