<?php

declare(strict_types=1);

/*
 * zlib fails in `Orbel\Foundation`, for a test in its own process: PHP calls a function of the current namespace
 * before the global one.
 */

namespace Orbel\Foundation;

function gzencode(string $data, int $level = -1, int $encoding = ZLIB_ENCODING_GZIP): false
{
    return false;
}
