<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Config\Env;
use Orbel\Foundation\Application;
use Orbel\Routing\Group;
use Orbel\Routing\Route;

/**
 * An API of a few routes, for a test of how Orbel answers rather than of what a domain does.
 */
final class Api
{
    private const array SETTINGS = [
        'APP_ENV' => 'testing',
        'DATABASE_URL' => 'sqlite::memory:',
        'LOG_LEVEL' => 'emergency',
        'CACHE_PATH' => '/nowhere/orbel',
    ];

    /**
     * @param list<Route|Group> $routes
     * @param array<string, string> $settings over those of a test, which writes no file
     */
    public static function of(array $routes, array $settings = []): Application
    {
        return self::with($settings)->routes($routes);
    }

    /**
     * An API without routes yet.
     *
     * @param array<string, string> $settings
     */
    public static function with(array $settings = []): Application
    {
        return new Application(new Env($settings + self::SETTINGS));
    }
}
