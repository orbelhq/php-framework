<?php

declare(strict_types=1);

namespace Witness\Parcels\Infrastructure;

use Orbel\Http\Client\Http;
use Override;
use Witness\Parcels\Application\Carrier;

final readonly class HttpCarrier implements Carrier
{
    #[Override]
    public function announce(string $url): void
    {
        Http::post($url, ['parcels' => 1]);
    }
}
