<?php

declare(strict_types=1);

namespace Orbel\Validation\Reader;

use Orbel\Validation\FieldPath;
use Orbel\Validation\Schema\NamedSchemas;
use Orbel\Validation\Schema\Schema;

/** @internal */
interface ValueReader
{
    /** `null` once the path says why the value is refused. */
    public function read(mixed $sent, FieldPath $path): mixed;

    /** What it accepts. */
    public function schema(NamedSchemas $named): Schema;
}
