<?php

declare(strict_types=1);

namespace Errands\Services\Application;

use Errands\Services\Domain\CallId;
use Orbel\Application\Caller;

interface AnswerQueries
{
    public function countAnswers(Caller $caller, CallId $callId): AnswerCountView;
}
