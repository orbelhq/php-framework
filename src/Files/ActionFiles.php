<?php

declare(strict_types=1);

namespace Orbel\Files;

use Closure;
use LogicException;
use Orbel\Observability\Log;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Failure;
use Throwable;

/**
 * Stores the files of an action before its transaction, and erases after it those that no aggregate kept (B6).
 *
 * @internal
 */
final class ActionFiles
{
    /** @var array<class-string, true> the actions that add files, known at the start */
    private array $adding = [];

    /** The one of the action in progress: this thread runs one at a time. */
    private ?FileBatch $batch = null;

    public function __construct(private readonly StoredFiles $stored) {}

    /** @param class-string $action the one whose constructor asks for `Files` */
    public function of(string $action): Files
    {
        $this->adding[$action] = true;

        return new Files($this, $this->stored);
    }

    /**
     * @template T
     * @param class-string $action
     * @param list<ReceivedFile> $received
     * @param Closure(): T $work
     * @return T
     */
    public function during(string $action, array $received, Closure $work): mixed
    {
        if ($received === [] && !isset($this->adding[$action])) {
            return $work();
        }

        $batch = new FileBatch();
        $this->stored->open($batch->id, array_column($received, 'file'));
        $this->batch = $batch;

        try {
            array_walk($received, fn(ReceivedFile $one) => $this->put($batch, $one));
            $result = $work();
        } catch (Throwable $error) {
            $this->closeAfter($error, $batch);

            throw $error;
        }

        $this->close($batch);

        return $result;
    }

    /** In the transaction of the action: when it is undone, nothing knows this file any more. */
    public function add(ReceivedFile $made): void
    {
        $batch = $this->batch ?? throw new LogicException('Only an action adds a file, while it runs (B41).');
        $this->stored->note($batch->id, [$made->file]);
        $this->put($batch, $made);
    }

    private function put(FileBatch $batch, ReceivedFile $received): void
    {
        $batch->hold($received->file);
        $this->stored->put($batch->id, $received);
    }

    private function closeAfter(Throwable $error, FileBatch $batch): void
    {
        // Nobody knows yet whether the aggregate kept its files, or the store would make the caller wait again.
        $isForLater = $error instanceof FileStoreUnavailable
            || ($error instanceof DatabaseError && $error->failure === Failure::CommitUnknown);

        if ($isForLater) {
            $this->batch = null;
        } else {
            $this->close($batch);
        }
    }

    /** The action is over, so its caller never receives this error: the cleaning does it again. */
    private function close(FileBatch $batch): void
    {
        $this->batch = null;

        try {
            $this->stored->close([$batch->id => $batch->files]);
        } catch (Throwable $error) {
            Log::exception($error);
        }
    }
}
