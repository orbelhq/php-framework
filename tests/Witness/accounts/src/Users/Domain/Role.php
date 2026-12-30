<?php

declare(strict_types=1);

namespace Accounts\Users\Domain;

enum Role: string
{
    case Member = 'member';
    case Team = 'team';
    case Admin = 'admin';
}
