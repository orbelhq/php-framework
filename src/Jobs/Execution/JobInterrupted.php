<?php

declare(strict_types=1);

namespace Orbel\Jobs\Execution;

use RuntimeException;

/**
 * The worker had to stop before the end of the job.
 *
 * @internal
 */
final class JobInterrupted extends RuntimeException {}
