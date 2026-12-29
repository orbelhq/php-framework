<?php

declare(strict_types=1);

namespace Witness\Previews\Application;

use Orbel\Application\View;

final readonly class VersionView extends View
{
    public function __construct(public string $version) {}
}
