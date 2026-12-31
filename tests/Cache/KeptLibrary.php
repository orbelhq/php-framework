<?php

declare(strict_types=1);

namespace Orbel\Tests\Cache;

use Orbel\Cache\Cache;
use Orbel\Cache\ProjectStore;
use Orbel\Composition\Discovery\ProjectClasses;
use Orbel\Tests\Cache\Library\PagesView;
use Orbel\Tests\Cache\Library\TitleView;
use Orbel\Tests\Persistence\TestDatabase;

/** Titles that a query reads, and that a cache keeps. */
final class KeptLibrary
{
    public readonly TestDatabase $base;

    public readonly Cache $cache;

    /** @var list<string> what the queries read, in order */
    public private(set) array $reads = [];

    public function __construct(
        public readonly ProjectCache $kept = new ProjectCache(),
        ?TestDatabase $copy = null,
    ) {
        apcu_clear_cache();
        ProjectClasses::readAtTheStart([TitleView::class, PagesView::class]);
        $base = TestDatabase::withCrates('sqlite:');
        $this->base = $copy === null ? $base : $base->withCopy($copy);
        $this->cache = new Cache(new ProjectStore($kept), $this->base->transaction, $this->base->readSide);
    }

    /** @return string the title of this query, or the one that is kept */
    public function title(string $title): string
    {
        $query = $this->cache->remember('title', 60, fn(): TitleView => $this->read($title));

        return $query->get(TitleView::class)->title;
    }

    public function read(string $title): TitleView
    {
        $this->reads[] = $title;

        return new TitleView($title);
    }
}
