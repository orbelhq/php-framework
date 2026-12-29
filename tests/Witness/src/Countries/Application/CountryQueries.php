<?php

declare(strict_types=1);

namespace Witness\Countries\Application;

use Orbel\Application\Caller;
use Witness\Countries\Domain\CountryCode;
use Witness\Countries\Domain\Price;

final readonly class CountryQueries
{
    public function getCountry(Caller $caller, CountryCode $countryCode, CountryInput $input): CountryView
    {
        $countryCode->open();
        $priceForEachGuest = new Price(1_250, 'EUR');

        return new CountryView($countryCode, $input->guests, $priceForEachGuest->times($input->guests));
    }
}
