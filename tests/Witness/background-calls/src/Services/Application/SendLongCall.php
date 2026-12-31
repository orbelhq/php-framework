<?php

declare(strict_types=1);

namespace Errands\Services\Application;

use Errands\Services\Domain\Answer;
use Errands\Services\Domain\AnswerId;
use Errands\Services\Domain\AnswerRepository;
use Errands\Services\Domain\CallId;
use Orbel\Application\Caller;
use Orbel\Application\UnitOfWork;

final readonly class SendLongCall
{
    public function __construct(
        private ServiceGateway $services,
        private AnswerRepository $answers,
        private UnitOfWork $work,
    ) {}

    public function run(Caller $caller, CallId $callId, string $url): void
    {
        $answer = Answer::keep(AnswerId::new(), $callId, $url, $this->services->callWithMoreTime($url));
        $this->work->run(fn() => $this->answers->save($answer));
    }
}
