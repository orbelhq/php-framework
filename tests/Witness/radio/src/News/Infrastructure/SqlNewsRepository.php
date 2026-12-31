<?php

declare(strict_types=1);

namespace Radio\News\Infrastructure;

use Orbel\Persistence\Database;
use Override;
use Radio\News\Domain\News;
use Radio\News\Domain\NewsRepository;

final readonly class SqlNewsRepository implements NewsRepository
{
    public function __construct(private Database $database) {}

    #[Override]
    public function save(News $news): void
    {
        $this->database->save('news', $news);
    }
}
