<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

final readonly class Diary
{
    public function __construct(public Mood $mood) {}
}
