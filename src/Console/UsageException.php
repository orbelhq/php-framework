<?php

declare(strict_types=1);

namespace Orbel\Console;

use InvalidArgumentException;

/**
 * A command line that the command cannot run, such as a missing argument: its message says how to write it, and the
 * exit code is 2.
 */
final class UsageException extends InvalidArgumentException {}
