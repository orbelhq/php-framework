<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use InvalidArgumentException;
use Orbel\Cache\Cache;
use Orbel\Cache\Counter;
use Orbel\Config\Env;
use Orbel\Container\Container;
use Orbel\Database\Database;
use Orbel\Database\DatabaseUrl;
use Orbel\Filesystem\Uploads;
use Orbel\Http\TrustedProxies;
use Orbel\Log\Logger;
use Orbel\Session\CachedSessions;
use Orbel\Session\RequireSession;
use Orbel\Session\Sessions;
use Orbel\Session\SessionStore;
use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface;

/**
 * The services that the settings of the environment build. A wrong value stops the start.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Services
{
    public static function of(Env $env, string $folder): Container
    {
        $container = new Container();
        $container->instance(Container::class, $container);
        $container->instance(Env::class, $env);
        $container->instance(LoggerInterface::class, new Logger($env->get('LOG_LEVEL', 'info')));
        $container->instance(Hosts::class, new Hosts($env->hosts('APP_HOSTS')));
        $container->instance(TrustedProxies::class, new TrustedProxies($env->get('TRUSTED_PROXIES')));
        $url = $env->get('DATABASE_URL', DatabaseUrl::DEFAULT);
        $container->instance(Database::class, Database::open($url, $folder));
        $container->instance(Uploads::class, new Uploads($env->path('UPLOAD_PATH', 'storage/uploads')));
        self::addCache($container, new Cache($env->path('CACHE_PATH', 'storage/cache')));
        self::addSessions($container, $env);

        return $container;
    }

    private static function addCache(Container $container, Cache $cache): void
    {
        $container->instance(Cache::class, $cache);
        $container->instance(CacheInterface::class, $cache);
        $container->instance(Counter::class, $cache);
    }

    /**
     * @throws InvalidArgumentException when the lifetime is below one second: the sessions would last forever
     */
    private static function addSessions(Container $container, Env $env): void
    {
        $lifetime = $env->int('SESSION_LIFETIME', 7200);
        $acceptsCookie = $env->bool('SESSION_COOKIE');

        if ($lifetime < 1) {
            throw new InvalidArgumentException(sprintf('SESSION_LIFETIME must be 1 or more, not %d.', $lifetime));
        }

        $container->factory(SessionStore::class, static fn(Container $built): SessionStore => new CachedSessions(
            $built->make(Cache::class),
        ));
        $container->factory(Sessions::class, static fn(Container $built): Sessions => new Sessions(
            $built->make(SessionStore::class),
            $lifetime,
        ));
        $container->factory(RequireSession::class, static fn(Container $built): RequireSession => new RequireSession(
            $built->make(Sessions::class),
            $acceptsCookie,
        ));
    }
}
