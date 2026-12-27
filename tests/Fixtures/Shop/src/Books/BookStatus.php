<?php

declare(strict_types=1);

namespace App\Books;

enum BookStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
}
