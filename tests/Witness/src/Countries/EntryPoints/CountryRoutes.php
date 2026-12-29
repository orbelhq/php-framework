<?php

declare(strict_types=1);

namespace Witness\Countries\EntryPoints;

use Orbel\Routing\Route;
use Witness\Countries\Application\CountryQueries;

Route::get('/v1/countries/{countryCode}', CountryQueries::class, 'getCountry')->public();
