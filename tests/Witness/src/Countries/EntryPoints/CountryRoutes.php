<?php

declare(strict_types=1);

namespace Witness\Countries\EntryPoints;

use Orbel\Routing\Route;
use Witness\Countries\Application\CountryQueries;

Route::get('/v1/countries/{countryCode}', CountryQueries::class, 'getCountry')->public();
Route::get('/v1/deprecated-countries/{countryCode}', CountryQueries::class, 'getCountry')
    ->public()
    ->deprecated(since: '2026-01-15', until: '2026-06-30', guide: 'https://example.com/countries-guide');
Route::get('/v1/soon-deprecated-countries/{countryCode}', CountryQueries::class, 'getCountry')
    ->public()
    ->deprecated(since: '2098-01-15', until: '2099-06-30', guide: 'https://example.com/countries-guide');
