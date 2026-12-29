<?php

declare(strict_types=1);

use FeatureInput\Quotes\Application\NewQuote;
use FeatureInput\Quotes\Application\OldQuote;
use Orbel\Routing\Route;

Route::get('/v1/previews', NewQuote::class)->public()->feature('preview');
Route::get('/v1/quotes', NewQuote::class)->public()->feature('preview', otherwise: OldQuote::class);
