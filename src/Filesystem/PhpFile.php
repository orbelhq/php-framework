<?php

declare(strict_types=1);

namespace Orbel\Filesystem;

use Closure;
use RuntimeException;

/**
 * A PHP file of the project that returns a function, such as a routes, config or seed file: Orbel calls the
 * function with what the file works on, so each file declares the type of its parameter.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class PhpFile
{
    /**
     * @param string $example the function the file returns, shown when it returns something else
     *
     * @throws RuntimeException when there is no such file, or it returns no function
     */
    public static function closure(string $path, string $example): Closure
    {
        if (!is_file($path)) {
            throw new RuntimeException(sprintf('There is no %s: run the command in a project.', $path));
        }

        $closure = require $path;

        if (!$closure instanceof Closure) {
            throw new RuntimeException(sprintf('%s must return a function: %s', $path, $example));
        }

        return $closure;
    }
}
