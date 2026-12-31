<?php

declare(strict_types=1);

namespace Errands\Services\Application;

use Errands\Services\Domain\Answer;
use Errands\Services\Domain\AnswerId;
use Errands\Services\Domain\AnswerRepository;
use Orbel\Application\Caller;
use Orbel\Application\UnitOfWork;

final readonly class SendCall
{
    public function __construct(
        private ServiceGateway $services,
        private AnswerRepository $answers,
        private UnitOfWork $work,
    ) {}

    public function run(Caller $caller, SendCallInput $input): void
    {
        if ($input->keepsEachAnswer) {
            $this->callOnce($input->url, $input);
            $this->callOnce($input->nextUrl, $input);

            return;
        }

        $bytes = $this->services->call($input->url, $input);

        if ($input->nextUrl !== '') {
            $this->services->call($input->nextUrl, $input);
        }

        $this->keep(Answer::keep(AnswerId::new(), $input->callId, $input->url, $bytes));
    }

    private function callOnce(string $url, SendCallInput $input): void
    {
        if ($url !== '' && !$this->work->run(fn(): bool => $this->answers->has($input->callId, $url))) {
            $this->keep(Answer::keep(AnswerId::new(), $input->callId, $url, $this->services->call($url, $input)));
        }
    }

    private function keep(Answer $answer): void
    {
        $this->work->run(fn() => $this->answers->save($answer));
    }
}
