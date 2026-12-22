<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use InvalidArgumentException;
use Orbel\Cache\Cache;
use Orbel\Cache\Counter;
use Orbel\Cache\Locks;
use Orbel\Config\Env;
use Orbel\Container\Container;
use Orbel\Data\Storage;
use Orbel\Database\Database;
use Orbel\Http\TrustedProxies;
use Orbel\Log\Logger;
use Orbel\Routing\Router;
use Orbel\Session\RequireSession;
use Orbel\Session\Sessions;
use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface;

/**
 * Registers the services read from `.env`: storage, cache, sessions, database, logger, hosts and trusted
 * proxies.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Services
{
    public static function register(Container $container, Env $env, string $basePath): void
    {
        self::storage($container, $env, $env->path('STORAGE_PATH', $basePath . '/storage'));
        self::sessions($container, $env);
        $container->set(Database::class, static fn(): Database => Database::fromEnv($env));
        self::logger($container, new Logger($env->get('LOG_LEVEL', 'debug')));
        $container->instance(Hosts::class, new Hosts($env->hosts('APP_HOSTS')));
        $container->instance(TrustedProxies::class, new TrustedProxies($env->get('TRUSTED_PROXIES')));
    }

    /**
     * The JSON files, or the database when `STORAGE_DRIVER=database`, and the cache in the same folder.
     */
    private static function storage(Container $container, Env $env, string $storage): void
    {
        $database = static fn(): Database => $container->make(Database::class);
        $sql = $env->get('STORAGE_DRIVER', 'json') === 'database';
        $unique = static fn(string $table): array => $container->make(Router::class)->unique($table);
        $rows = new Storage($storage, $sql ? $database : null)->unique($unique);
        $container->instance(Storage::class, $rows);
        self::cache($container, new Cache($storage . '/cache'));
        $container->instance(Locks::class, new Locks($storage . '/cache/locks'));
    }

    private static function cache(Container $container, Cache $cache): void
    {
        $container->instance(Cache::class, $cache);
        $container->instance(CacheInterface::class, $cache);
        $container->instance(Counter::class, $cache);
    }

    private static function sessions(Container $container, Env $env): void
    {
        $lifetime = self::lifetime($env);
        $cookies = $env->bool('SESSION_COOKIE');
        $container->set(Sessions::class, static fn(): Sessions => new Sessions(
            $container->make(CacheInterface::class),
            $lifetime,
        )->counting($container->make(Counter::class)));
        $container->set(RequireSession::class, static fn(): RequireSession => new RequireSession(
            $container->make(Sessions::class),
            $cookies,
        ));
    }

    /**
     * `SESSION_LIFETIME`, checked at startup: a lifetime below one second would keep the sessions forever.
     */
    private static function lifetime(Env $env): int
    {
        $lifetime = $env->int('SESSION_LIFETIME', 7200);

        return $lifetime < 1
            ? throw new InvalidArgumentException(
                sprintf('SESSION_LIFETIME must be 1 second or more, not %d.', $lifetime),
            )
            : $lifetime;
    }

    private static function logger(Container $container, Logger $logger): void
    {
        $container->instance(Logger::class, $logger);
        $container->instance(LoggerInterface::class, $logger);
    }
}
