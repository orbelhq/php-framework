<?php

declare(strict_types=1);

namespace Radio\News\Domain;

use Orbel\Domain\AggregateRoot;
use Radio\News\Domain\Events\NewsPublished;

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
