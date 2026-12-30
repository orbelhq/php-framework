<?php

declare(strict_types=1);

namespace Courier\Deliveries\Infrastructure;

use Courier\Deliveries\Application\DeliveryQueries;
use Courier\Deliveries\Application\DeliverySettingsView;
use Orbel\Application\Caller;
use Orbel\Config\Settings;
use Override;

final readonly class ConfiguredDeliveryQueries implements DeliveryQueries
{
    private DeliverySettingsView $settings;

    public function __construct(Settings $settings)
    {
        $this->settings = new DeliverySettingsView(
            $settings->text('DELIVERY_URL'),
            $settings->integer('DELIVERY_ATTEMPTS', min: 1, max: 5),
            $settings->boolean('DELIVERY_IS_TEST'),
        );
    }

    #[Override]
    public function getSettings(Caller $caller): DeliverySettingsView
    {
        return $this->settings;
    }
}
