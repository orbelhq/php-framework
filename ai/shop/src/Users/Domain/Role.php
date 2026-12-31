<?php

declare(strict_types=1);

namespace App\Users\Domain;

enum Role: string
{
    case Member = 'member';
    case Team = 'team';
}
