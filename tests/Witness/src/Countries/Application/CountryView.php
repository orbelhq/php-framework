<?php

declare(strict_types=1);

namespace Witness\Countries\Application;

use Orbel\Application\View;
use Witness\Countries\Domain\CountryCode;
use Witness\Countries\Domain\Price;

final readonly class CountryView extends View
{
    public function __construct(public CountryCode $countryCode, public int $guests, public Price $price) {}
}
