<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Foundation;

use LogicException;
use Nyholm\Psr7\ServerRequest;
use Orbel\Container\Container;
use Orbel\Foundation\ControllerInvoker;
use Orbel\Foundation\RouteHandler;
use Orbel\Tests\Fixtures\UnreadTables;
use Orbel\Validation\Validator;
use PHPUnit\Framework\TestCase;

final class RouteHandlerTest extends TestCase
{
    public function testARequestThatTheRouterDidNotMatchIsRefused(): void
    {
        $handler = new RouteHandler(new ControllerInvoker(new Container(), new Validator(UnreadTables::get())));

        $this->expectExceptionObject(new LogicException('The request has no matched route.'));
        $handler->handle(new ServerRequest('GET', '/v1/users'));
    }
}
