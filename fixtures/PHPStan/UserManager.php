<?php

declare(strict_types=1);

namespace Orbel\Fixtures\PHPStan;

final class UserManager
{
    public string $items = '';

    public function getData(string $prefix, string $tmpPath): string
    {
        $data = $tmpPath . $this->items;
        $name = 'data';

        return $data . $$name;
    }
}

function format_misc(string $title): string
{
    return $title;
}
