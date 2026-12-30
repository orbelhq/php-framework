<?php

declare(strict_types=1);

namespace Energy\Meters\Domain;

interface ReadingRepository
{
    public function save(Reading $reading): void;
}
