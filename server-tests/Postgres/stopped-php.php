<?php

declare(strict_types=1);

// Awaits an answer of 20 seconds, and stops after one, in the way that STOPPED_BY names.

use Orbel\Database\Database;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

pcntl_async_signals(true);
pcntl_signal(SIGALRM, static function (): never {
    if (getenv('STOPPED_BY') === 'memory') {
        ini_set('memory_limit', '64M');
        echo str_repeat(' ', 100_000_000);
    }

    exit(255);
});
pcntl_alarm(1);
Database::open((string) getenv('POSTGRES_URL'), '')->select('SELECT pg_sleep(20)');
