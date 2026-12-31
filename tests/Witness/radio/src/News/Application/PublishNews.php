<?php

declare(strict_types=1);

namespace Radio\News\Application;

use Orbel\Application\Caller;
use Radio\News\Domain\News;
use Radio\News\Domain\NewsId;
use Radio\News\Domain\NewsRepository;

final readonly class PublishNews
{
    public function __construct(private NewsRepository $news) {}

    public function run(Caller $caller, string $readerId): void
    {
        $this->news->save(News::publish(NewsId::new(), $readerId));
    }
}
