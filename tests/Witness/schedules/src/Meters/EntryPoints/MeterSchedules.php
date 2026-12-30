<?php

declare(strict_types=1);

use Energy\Meters\Application\ReadMeter;
use Energy\Meters\Application\RecordEvenHour;
use Energy\Meters\Application\RecordOddHour;
use Orbel\Jobs\Schedule;

Schedule::every('1 minute', ReadMeter::class)->timeout('2 minutes');
Schedule::cron('* */2 * * *', RecordEvenHour::class)->timeZone('Asia/Tokyo');
Schedule::cron('* 1-23/2 * * *', RecordOddHour::class)->timeZone('Asia/Tokyo');
