<?php

declare(strict_types=1);

/*
 * A worker whose route ends PHP, `/fill` by a fatal error and `/exit` by itself, for a test that runs it in its own
 * process. Its arguments are the method of the runner, `run` or `serve`, and the name of the route.
 */

use Nyholm\Psr7\ServerRequest;
use Orbel\Foundation\WorkerRunner;
use Orbel\Routing\Route;
use Orbel\Tests\Fixtures\Api;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$arguments = (array) ($_SERVER['argv'] ?? []);
$path = in_array('exit', $arguments, true) ? '/exit' : '/fill';
$_SERVER = [...$_SERVER, 'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $path, 'SERVER_PROTOCOL' => 'HTTP/1.1'];
$fill = static fn(): array => ['rows' => array_fill(0, 1 << 24, 'row')];
$exit = static fn(): never => exit;
$routes = [Route::get('/fill', $fill), Route::get('/exit', $exit)];

$runner = new WorkerRunner(Api::of($routes, ['LOG_LEVEL' => 'info']));

if (in_array('serve', $arguments, true)) {
    $runner->serve(
        static fn(): ServerRequest => new ServerRequest('GET', 'http://localhost' . $path),
        static function (): void {
            echo 'answered';
        },
    );
} else {
    $runner->run();
}
