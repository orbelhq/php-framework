<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Foundation;

use LogicException;
use Nyholm\Psr7\ServerRequest;
use Orbel\Container\Container;
use Orbel\Foundation\ControllerInvoker;
use Orbel\Foundation\RouteHandler;
use Orbel\Routing\Router;
use Orbel\Tests\Fixtures\UnreadTables;
use Orbel\Validation\Validator;
use PHPUnit\Framework\TestCase;

final class RouteHandlerTest extends TestCase
{
    public function testARequestThatTheRouterDidNotMatchIsRefused(): void
    {
        $invoker = new ControllerInvoker(new Container(), new Validator(UnreadTables::get()));
        $handler = new RouteHandler($invoker, new Router());

        $this->expectExceptionObject(new LogicException('The request has no matched route.'));
        $handler->handle(new ServerRequest('GET', '/v1/users'));
    }
}
