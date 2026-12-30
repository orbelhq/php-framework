<?php

declare(strict_types=1);

namespace Orbel\Cache;

use Closure;
use Orbel\Observability\Log;
use Override;
use Psr\SimpleCache\CacheInterface;
use Throwable;

/**
 * The cache of a driver that the project wrote.
 *
 * @internal
 */
final readonly class ProjectStore implements CacheDriver
{
    public function __construct(private CacheInterface $cache) {}

    #[Override]
    public function read(string $name): ?string
    {
        $text = $this->ask(fn(): mixed => $this->cache->get($name));

        return is_string($text) ? $text : null;
    }

    #[Override]
    public function write(string $name, string $text, int $seconds): void
    {
        $isKept = $this->ask(fn(): bool => $this->cache->set($name, $text, $seconds));

        if ($isKept === false) {
            self::warn('The value was not kept.');
        }
    }

    #[Override]
    public function remove(string $name): void
    {
        if ($this->ask(fn(): bool => $this->cache->delete($name)) === false) {
            self::warn('The value was not removed.');
        }
    }

    /** PSR-16 cannot do it in one step, so each server has its own turns. */
    #[Override]
    public function takeTurn(string $name, int $seconds): bool
    {
        return !apcu_enabled() || apcu_add(self::turnOf($name), true, $seconds);
    }

    #[Override]
    public function endTurn(string $name): void
    {
        apcu_delete(self::turnOf($name));
    }

    /**
     * @template T
     * @param Closure(): T $question
     * @return ?T null when the driver fails, with an error of any class
     */
    private function ask(Closure $question): mixed
    {
        try {
            return $question();
        } catch (Throwable $error) {
            self::warn($error->getMessage());

            return null;
        }
    }

    private static function warn(string $reason): void
    {
        Log::warn('cache.failed', 'The cache of the project failed', ['exception.message' => $reason]);
    }

    private static function turnOf(string $name): string
    {
        return "orbel:cache-turn.{$name}";
    }
}
