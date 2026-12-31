<?php

declare(strict_types=1);

namespace Orbel\Files;

use RuntimeException;

/**
 * No file can be stored, read or erased for now: another try right after would only wait again.
 *
 * @internal
 */
final class FileStoreUnavailable extends RuntimeException
{
    /** In seconds (B47). */
    public const int RETRY_AFTER = 30;
}
