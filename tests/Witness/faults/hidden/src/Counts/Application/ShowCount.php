<?php

declare(strict_types=1);

namespace Hidden\Counts\Application;

use Orbel\Action\Caller;

final class ShowCount extends Counter
{
    public function run(Caller $caller): CountView
    {
        return new CountView($this->next());
    }
}
