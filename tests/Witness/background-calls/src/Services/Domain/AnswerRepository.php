<?php

declare(strict_types=1);

namespace Errands\Services\Domain;

interface AnswerRepository
{
    public function has(CallId $callId, string $url): bool;

    public function save(Answer $answer): void;
}
