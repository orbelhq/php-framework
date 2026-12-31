<?php

declare(strict_types=1);

namespace Errands\Services\Infrastructure;

use Errands\Services\Domain\Answer;
use Errands\Services\Domain\AnswerRepository;
use Errands\Services\Domain\CallId;
use Orbel\Persistence\Database;
use Orbel\Persistence\NotFound;
use Override;

final readonly class SqlAnswerRepository implements AnswerRepository
{
    public function __construct(private Database $database) {}

    #[Override]
    public function has(CallId $callId, string $url): bool
    {
        try {
            $this->database->get(Answer::class, 'FROM answers WHERE call_id = ? AND url = ?', $callId, $url);
        } catch (NotFound) {
            return false;
        }

        return true;
    }

    #[Override]
    public function save(Answer $answer): void
    {
        $this->database->save('answers', $answer);
    }
}
