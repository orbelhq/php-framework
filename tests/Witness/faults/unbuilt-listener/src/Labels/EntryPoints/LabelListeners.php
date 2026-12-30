<?php

declare(strict_types=1);

use Orbel\Jobs\Listen;
use Unbuilt\Labels\Application\PrintLabel;

Listen::to('LabelAsked', PrintLabel::class);
