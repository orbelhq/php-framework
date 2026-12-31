<?php

declare(strict_types=1);

namespace Relay\Deliveries\Infrastructure;

use Orbel\Http\Client\Http;
use Override;
use Relay\Deliveries\Application\DeliveryGateway;
use Relay\Deliveries\Application\DeliveryView;

final readonly class HttpDeliveryGateway implements DeliveryGateway
{
    #[Override]
    public function get(string $url): DeliveryView
    {
        $answer = Http::get($url)->read(DeliveryResponse::class);

        return new DeliveryView(
            $answer->trackingNumber,
            $answer->grams,
            $answer->note,
            $answer->price,
            $answer->currency,
            count(array_map(static fn(LabelResponse $label): string => $label->text, $answer->labels)),
        );
    }
}
