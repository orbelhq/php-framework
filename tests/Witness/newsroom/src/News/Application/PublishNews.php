<?php

declare(strict_types=1);

namespace Newsroom\News\Application;

use Newsroom\News\Domain\News;
use Newsroom\News\Domain\NewsId;
use Newsroom\News\Domain\NewsRepository;
use Orbel\Application\Caller;

final readonly class PublishNews
{
    public function __construct(private NewsRepository $news) {}

    public function run(Caller $caller, string $readerId): void
    {
        $this->news->save(News::publish(NewsId::new(), $readerId));
    }
}
