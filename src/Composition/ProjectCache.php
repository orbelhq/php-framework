<?php

declare(strict_types=1);

namespace Orbel\Composition;

use Closure;
use InvalidArgumentException;
use LogicException;
use Orbel\Cache\Cache;
use Orbel\Cache\CacheDriver;
use Orbel\Cache\CacheStore;
use Orbel\Cache\DatabaseStore;
use Orbel\Cache\MemcachedStore;
use Orbel\Cache\MemcachedUrl;
use Orbel\Cache\ProjectStore;
use Orbel\Cache\RedisStore;
use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\Config\StoreSettings;

/**
 * The cache of the project, in the place that CACHE_STORE names.
 *
 * @internal
 */
final readonly class ProjectCache
{
    /** @var array<string, class-string<CacheStore>> the places that the project adds, by word */
    private array $added;

    public function __construct(
        private StoreSettings $settings,
        private ProjectFolder $project,
        private ProjectDatabases $databases,
        private ProjectStores $stores,
        private Substitutes $substitutes,
    ) {
        $this->added = $this->placesOfTheProject();
    }

    /**
     * @param Closure(class-string): object $build
     * @return array<class-string, object> none in a project that does not enable it
     */
    public function objects(Closure $build): array
    {
        if ($this->settings->cache() !== '') {
            $cache = new Cache($this->driver($build), $this->databases->transaction, $this->databases->reads);

            return [Cache::class => $cache];
        }

        return $this->project->calls('Cache', 'Cache')
            ? throw new LogicException('This project uses Cache, and CACHE_STORE is missing. Run: orbel add cache (R4)')
            : [];
    }

    /** @param Closure(class-string): object $build */
    private function driver(Closure $build): CacheDriver
    {
        $word = $this->settings->cache();

        if (isset($this->added[$word])) {
            return self::added($this->substitutes->objects[CacheStore::class] ?? $build($this->added[$word]));
        }

        return match (true) {
            $word === 'database' => new DatabaseStore($this->databases->main, $this->databases->transaction),
            $word === 'memcached' => new MemcachedStore(MemcachedUrl::of($this->settings->memcachedUrl())),
            $word === 'redis' && $this->stores->redis !== null => new RedisStore($this->stores->redis),
            default => throw new InvalidArgumentException(
                "CACHE_STORE is \"{$word}\". Write one of these words: "
                . implode(', ', [...StoreSettings::OF_THE_CACHE, ...array_keys($this->added)]) . ' (K19).',
            ),
        };
    }

    private static function added(object $place): ProjectStore
    {
        return $place instanceof CacheStore
            ? new ProjectStore($place->open())
            : throw new LogicException($place::class . ' is not a CacheStore.');
    }

    /** @return array<string, class-string<CacheStore>> */
    private function placesOfTheProject(): array
    {
        $added = [];

        foreach ($this->project->infrastructureOf(CacheStore::class) as $class) {
            $word = $class::name();

            if (isset($added[$word]) || in_array($word, StoreSettings::OF_THE_CACHE, true)) {
                throw new LogicException(
                    "{$class}::name() gives \"{$word}\", which is taken. Give another word (K19).",
                );
            }

            $added[$word] = $class;
        }

        return $added;
    }
}
