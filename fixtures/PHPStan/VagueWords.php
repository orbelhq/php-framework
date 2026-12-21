<?php

declare(strict_types=1);

namespace Orbel\Fixtures\PHPStan;

enum Status
{
    case Thing;
}

final class Limits
{
    public const int HTTPData = 1;

    public string $data2 = '';

    public string $datas = '';

    public string $metadata = '';
}
