<?php

declare(strict_types=1);

namespace Orbel\Files;

use RuntimeException;

/**
 * No aggregate keeps this file. When an aggregate wants it, it is the one of another aggregate, or it is erased (B6).
 *
 * @internal
 */
final class FileNotFound extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('This file does not exist.');
    }
}
