<?php

declare(strict_types=1);

namespace Orbel\Jobs\Execution;

use RuntimeException;

/** @internal */
final class JobTimedOut extends RuntimeException {}
