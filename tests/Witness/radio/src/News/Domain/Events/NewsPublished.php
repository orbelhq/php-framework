<?php

declare(strict_types=1);

namespace Radio\News\Domain\Events;

use Radio\News\Domain\NewsId;

final readonly class NewsPublished
{
    public function __construct(public NewsId $newsId, public string $readerId) {}
}
