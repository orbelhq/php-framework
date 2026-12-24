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
use Orbel\Database\Migrator;
use Orbel\Filesystem\Uploads;
use Orbel\Http\RequestLog;
use Orbel\Http\TrustedProxies;
use Orbel\Idempotency\Keys;
use Orbel\Log\LogFormat;
use Orbel\Log\Logger;
use Orbel\Log\RequestLogger;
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
        // Deprecated, as is the `Application` that joins it: 4.0 injects neither, a class names what it uses.
        $container->instance(Container::class, $container);
        $container->instance(Env::class, $env);
        $container->instance(LoggerInterface::class, RequestLogger::around(self::logger($env)));
        $container->instance(Hosts::class, new Hosts($env->hosts('APP_HOSTS')));
        $container->instance(TrustedProxies::class, new TrustedProxies($env->get('TRUSTED_PROXIES')));
        $container->instance(Uploads::class, new Uploads($env->path('UPLOAD_PATH', 'storage/uploads')));
        self::addRequestLog($container, Logger::level($env->get('ACCESS_LOG_LEVEL', 'debug')));
        self::addDatabase($container, $env, $folder);
        self::addCache($container, new Cache($env->path('CACHE_PATH', 'storage/cache')));
        self::addSessions($container, $env);

        return $container;
    }

    private static function logger(Env $env): Logger
    {
        $format = LogFormat::named($env->get('LOG_FORMAT', LogFormat::Text->value));

        return new Logger($env->get('LOG_LEVEL', 'info'), format: $format);
    }

    /**
     * The line that each request writes, at the level `debug` unless it is set: the log of a server leaves it out.
     */
    private static function addRequestLog(Container $container, string $level): void
    {
        $container->factory(RequestLog::class, static fn(Container $built): RequestLog => new RequestLog(
            $built->make(LoggerInterface::class),
            $level,
        ));
    }

    private static function addCache(Container $container, Cache $cache): void
    {
        $container->instance(Cache::class, $cache);
        $container->instance(CacheInterface::class, $cache);
        $container->instance(Counter::class, $cache);
    }

    /**
     * The database, with its migrations and the keys of the idempotent routes that it holds.
     *
     * @throws InvalidArgumentException when a key would not last: no answer would be given again
     */
    private static function addDatabase(Container $container, Env $env, string $folder): void
    {
        $url = $env->get('DATABASE_URL', DatabaseUrl::DEFAULT);
        $database = Database::open($url, $folder, $env->get('DATABASE_READ_URL'));
        $lifetime = $env->int('IDEMPOTENCY_LIFETIME', 24 * 60 * 60);

        if ($lifetime < 1) {
            throw new InvalidArgumentException(sprintf('IDEMPOTENCY_LIFETIME must be 1 or more, not %d.', $lifetime));
        }

        $container->instance(Database::class, $database);
        $container->factory(Migrator::class, static fn(Container $built): Migrator => new Migrator(
            $built->make(Database::class),
            $folder . '/database/migrations',
        ));
        $container->factory(Keys::class, static fn(Container $built): Keys => new Keys(
            $built->make(Database::class),
            $lifetime,
        ));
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
