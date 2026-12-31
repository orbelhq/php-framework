<?php

declare(strict_types=1);

namespace Newsroom\News\Domain\Events;

use Newsroom\News\Domain\NewsId;

final readonly class NewsPublished
{
    public function __construct(public NewsId $newsId, public string $readerId) {}
}
