<?php

declare(strict_types=1);

namespace Newsroom\News\Infrastructure;

use Newsroom\News\Domain\News;
use Newsroom\News\Domain\NewsRepository;
use Orbel\Persistence\Database;
use Override;

final readonly class SqlNewsRepository implements NewsRepository
{
    public function __construct(private Database $database) {}

    #[Override]
    public function save(News $news): void
    {
        $this->database->save('news', $news);
    }
}
