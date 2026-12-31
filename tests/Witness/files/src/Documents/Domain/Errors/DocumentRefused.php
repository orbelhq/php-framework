<?php

declare(strict_types=1);

namespace Paperwork\Documents\Domain\Errors;

use Orbel\Domain\Error\Conflict;

final class DocumentRefused extends Conflict
{
    public static function always(): self
    {
        return new self('This document is refused.');
    }
}
