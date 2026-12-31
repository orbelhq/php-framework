<?php

declare(strict_types=1);

namespace Newsroom\News\Domain;

interface NewsRepository
{
    public function save(News $news): void;
}
