<?php

declare(strict_types=1);

namespace Witness\Previews\Application;

use Orbel\Application\Caller;

final readonly class GetNewVersion
{
    public function run(Caller $caller): VersionView
    {
        return new VersionView('new');
    }
}
