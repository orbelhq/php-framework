<?php

declare(strict_types=1);

use Errands\Services\Application\AnswerQueries;
use Orbel\Routing\Route;

Route::get('/v1/answers/{callId}', AnswerQueries::class, 'countAnswers')->public();
