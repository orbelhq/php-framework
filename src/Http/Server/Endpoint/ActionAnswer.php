<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Endpoint;

use Orbel\Application\Page;
use Orbel\Application\View;
use Orbel\Domain\FileId;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;

/**
 * What a route answers when its action succeeds.
 *
 * @internal
 */
interface ActionAnswer
{
    /** @param View|Page<View>|FileId|null $shown what the action returned */
    public function to(Request $request, View|Page|FileId|null $shown): OutgoingResponse;
}
