<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use Orbel\Http\Response;
use Orbel\Tests\Fixtures\Greeting;
use Orbel\Validation\ListOf;

/**
 * @extends Response<object>
 */
final class NestedResponse extends Response
{
    public Greeting $greeting;

    /** @var list<Greeting> */
    #[ListOf(Greeting::class)]
    public array $others;
}
