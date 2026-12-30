<?php

declare(strict_types=1);

use Orbel\Jobs\Listen;
use Printshop\Statistics\Application\CountNote;

Listen::to('OrderNoteAdded', CountNote::class)->timeout('6 seconds');
