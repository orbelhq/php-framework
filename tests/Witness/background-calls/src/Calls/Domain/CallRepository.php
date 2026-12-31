<?php

declare(strict_types=1);

namespace Errands\Calls\Domain;

interface CallRepository
{
    public function save(Call $call): void;
}
