<?php

declare(strict_types=1);

namespace Orbel\Routing;

use LogicException;
use Orbel\Application\PageRequest;
use Orbel\Clock\Duration;
use Orbel\Persistence\Engine\Engine;

/** The most that one request can send, receive and last. */
trait RouteBounds
{
    private const int LARGEST_BODY = 50 << 20;

    private const int LONGEST_TIMEOUT = 300;

    /** @internal */
    public private(set) int $maxBytes = 1 << 20;

    /** @internal */
    public private(set) int $timeoutSeconds = 30;

    /** @internal the usual time of a call when there is none */
    public private(set) ?int $callSeconds = null;

    /** @internal */
    public private(set) int $statementSeconds = Engine::STATEMENT_SECONDS;

    /** @internal */
    public private(set) int $maxItems = PageRequest::MAX;

    public function maxPageSize(int $items): self
    {
        if ($items < 1 || $items > 1_000) {
            throw new LogicException("{$this->path}: maxPageSize() accepts 1 to 1000 items (P22).");
        }

        $this->maxItems = $items;

        return $this;
    }

    /** `->maxBody('5 MB')`: 50 MB at most. */
    public function maxBody(string $size): self
    {
        $bytes = ByteSize::inBytes($size);

        if ($bytes === null || $bytes > self::LARGEST_BODY) {
            throw new LogicException("{$this->path}: write maxBody() as '5 MB' or '500 KB', 50 MB at most (P22).");
        }

        $this->maxBytes = $bytes;

        return $this;
    }

    /** `->timeout('2 minutes')`: 5 minutes at most. */
    public function timeout(string $duration): self
    {
        $seconds = Duration::inSeconds($duration);

        if ($seconds === null || $seconds > self::LONGEST_TIMEOUT) {
            throw new LogicException(
                "{$this->path}: write timeout() as '40 seconds' or '2 minutes', 5 minutes at most (P22).",
            );
        }

        $this->timeoutSeconds = $seconds;
        $this->callSeconds = $seconds;
        $this->statementSeconds = max(Engine::STATEMENT_SECONDS, $seconds);

        return $this;
    }
}
