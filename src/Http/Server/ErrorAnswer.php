<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Problem;
use Orbel\Observability\Log;
use Throwable;

/** @internal */
final class ErrorAnswer
{
    public static function to(Throwable $error): OutgoingResponse
    {
        $problem = ExceptionMapper::of($error);

        if ($problem === null || ExceptionMapper::isOutage($error)) {
            Log::exception($error);
        }

        return ($problem ?? Problem::internal())->response();
    }
}
