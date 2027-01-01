<?php

declare(strict_types=1);

namespace Orbel\Tests;

final class NewProject
{
    private const string STUBS = __DIR__ . '/../src/Persistence/Migration/stubs/every-project';

    public const string LOCKS = '20261229_000000_create_transaction_locks.sql';

    public const string LIMITS = '20261229_000001_create_rate_limits.sql';

    private const string TASKS = '20261229_000003_create_scheduled_tasks.sql';

    public static function empty(): string
    {
        $root = sys_get_temp_dir() . '/orbel-' . bin2hex(random_bytes(8));
        mkdir("{$root}/src", recursive: true);
        mkdir("{$root}/migrations");
        copy(self::STUBS . '/create_transaction_locks.sql', "{$root}/migrations/" . self::LOCKS);
        copy(self::STUBS . '/create_rate_limits.sql', "{$root}/migrations/" . self::LIMITS);
        copy(self::STUBS . '/create_locks.sql', "{$root}/migrations/20261229_000002_create_locks.sql");
        copy(self::STUBS . '/create_scheduled_tasks.sql', "{$root}/migrations/" . self::TASKS);

        return $root;
    }

    public static function with(string $file, string $content): string
    {
        $root = self::empty();
        mkdir(dirname("{$root}/{$file}"), recursive: true);
        file_put_contents("{$root}/{$file}", $content);

        return $root;
    }

    public static function thatCalls(string $service): string
    {
        // Several tests write this project, and PHP knows a class once.
        $action = 'AskSilence' . bin2hex(random_bytes(4));

        return self::with('src/Shop/EntryPoints/ShopRoutes.php', <<<PHP
            <?php
            final class {$action}
            {
                public function run(Orbel\Application\Caller \$caller): void
                {
                    Orbel\Http\Client\Http::get('http://{$service}');
                }
            }
            Orbel\Routing\Route::post('/v1/silences', {$action}::class, 204)
                ->public()->outsideTransaction()->timeout('2 seconds');
            PHP);
    }
}
