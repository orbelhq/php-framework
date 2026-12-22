<?php

declare(strict_types=1);

/*
 * A worker whose route fills the memory: PHP stops on a fatal error, for a test that runs it in its own process.
 */

use Orbel\Config\Env;
use Orbel\Container\Container;
use Orbel\Foundation\Application;
use Orbel\Foundation\WorkerRunner;
use Orbel\Log\Logger;
use Psr\Log\LoggerInterface;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$_SERVER = [...$_SERVER, 'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/fill', 'SERVER_PROTOCOL' => 'HTTP/1.1'];
$container = new Container();
$container->instance(Env::class, new Env([]));
$container->instance(LoggerInterface::class, new Logger());
$app = new Application($container);
$app->router->get('/fill', static fn(): array => ['rows' => array_fill(0, 1 << 24, 'row')]);

new WorkerRunner($app)->run();
