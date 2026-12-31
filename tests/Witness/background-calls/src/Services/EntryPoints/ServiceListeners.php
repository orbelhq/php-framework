<?php

declare(strict_types=1);

use Errands\Services\Application\SendCall;
use Errands\Services\Application\SendLongCall;
use Orbel\Jobs\Listen;

Listen::to('CallRequested', SendCall::class)->outsideTransaction()->timeout('6 seconds');
Listen::to('CallRequestedWithMoreTime', SendLongCall::class)->outsideTransaction()->timeout('40 seconds');
