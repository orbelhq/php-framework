<?php

declare(strict_types=1);

namespace Errands\Services\Infrastructure;

use Errands\Services\Application\AnswerCountView;
use Errands\Services\Application\AnswerQueries;
use Errands\Services\Application\KeptAnswerView;
use Errands\Services\Domain\CallId;
use Orbel\Application\Caller;
use Orbel\Persistence\Reads;
use Override;

final readonly class SqlAnswerQueries implements AnswerQueries
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function countAnswers(Caller $caller, CallId $callId): AnswerCountView
    {
        $answers = $this->reads->list(KeptAnswerView::class, 'FROM answers WHERE call_id = ? ORDER BY id', $callId);

        return new AnswerCountView(count($answers), array_first($answers)->bytes ?? 0);
    }
}
