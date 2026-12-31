<?php

declare(strict_types=1);

namespace Payments\Users\Domain;

enum Role: string
{
    case Seller = 'seller';
    case Admin = 'admin';
}
