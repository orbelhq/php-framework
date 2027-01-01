<?php

declare(strict_types=1);

namespace Orbel\Composition\Package;

use Orbel\Http\Server\Tools\ToolServer;

/**
 * A package that a project uses as soon as one of its routes is a tool.
 *
 * @internal
 */
interface ToolPackage extends Package
{
    public function toolServer(ToolServices $core): ToolServer;
}
