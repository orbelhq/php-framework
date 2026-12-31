<?php

declare(strict_types=1);

namespace App\Badges\Domain;

interface BadgeRepository
{
    public function save(Badge $badge): void;
}
