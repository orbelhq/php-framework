<?php

declare(strict_types=1);

namespace Witness\Previews\Application;

use Orbel\Action\Caller;

final readonly class GetOldVersion
{
    public function run(Caller $caller): VersionView
    {
        return new VersionView('old');
    }
}
