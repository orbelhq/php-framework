<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

enum Status: string
{
    case Draft = 'draft';
    case Published = 'published';
}
