<?php

declare(strict_types=1);

namespace Paperwork\Documents\Domain\Errors;

use Orbel\Domain\Error\Missing;

final class DocumentNotFound extends Missing
{
    public static function create(): self
    {
        return new self('This document does not exist.');
    }
}
