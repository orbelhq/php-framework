<?php

declare(strict_types=1);

/*
 * A worker whose route fills the memory: PHP stops on a fatal error, for a test that runs it in its own process.
 */

use Orbel\Foundation\WorkerRunner;
use Orbel\Routing\Route;
use Orbel\Tests\Fixtures\Api;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$_SERVER = [...$_SERVER, 'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/fill', 'SERVER_PROTOCOL' => 'HTTP/1.1'];
$fill = static fn(): array => ['rows' => array_fill(0, 1 << 24, 'row')];

new WorkerRunner(Api::of([Route::get('/fill', $fill)], ['LOG_LEVEL' => 'info']))->run();
