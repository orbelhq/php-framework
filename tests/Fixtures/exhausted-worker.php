<?php

declare(strict_types=1);

/*
 * A worker whose route fills the memory: PHP stops on a fatal error, for a test that runs it in its own process.
 * Its argument is the method of the runner, `run` or `serve`.
 */

use Nyholm\Psr7\ServerRequest;
use Orbel\Foundation\WorkerRunner;
use Orbel\Routing\Route;
use Orbel\Tests\Fixtures\Api;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$_SERVER = [...$_SERVER, 'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/fill', 'SERVER_PROTOCOL' => 'HTTP/1.1'];
$fill = static fn(): array => ['rows' => array_fill(0, 1 << 24, 'row')];

$runner = new WorkerRunner(Api::of([Route::get('/fill', $fill)], ['LOG_LEVEL' => 'info']));

if (in_array('serve', (array) ($_SERVER['argv'] ?? []), true)) {
    $runner->serve(
        static fn(): ServerRequest => new ServerRequest('GET', 'http://localhost/fill'),
        static function (): void {
            echo 'answered';
        },
    );
} else {
    $runner->run();
}
