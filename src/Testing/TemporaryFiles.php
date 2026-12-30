<?php

declare(strict_types=1);

namespace Orbel\Testing;

/**
 * The files whose names begin the same way. They go away with this object.
 *
 * @internal
 */
final readonly class TemporaryFiles
{
    public string $prefix;

    public function __construct()
    {
        $this->prefix = sys_get_temp_dir() . '/test_' . bin2hex(random_bytes(8));
    }

    public function __destruct()
    {
        $files = glob("{$this->prefix}*");
        array_map(unlink(...), $files === false ? [] : $files);
    }
}
