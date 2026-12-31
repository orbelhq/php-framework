<?php

declare(strict_types=1);

namespace Orbel\Files;

use Generator;
use Iterator;
use Orbel\Observability\Log;
use RuntimeException;

/** @internal */
final readonly class StoredFile
{
    /**
     * @param int $size in bytes
     * @param Iterator<string> $content in pieces
     */
    public function __construct(
        public string $name,
        public string $type,
        public int $size,
        private Iterator $content,
    ) {}

    /**
     * The caller already has the size: when the file stops before it, the server cuts the answer.
     *
     * @return Generator<string>
     */
    public function pieces(): Generator
    {
        $sent = 0;

        try {
            foreach ($this->content as $piece) {
                $sent += strlen($piece);

                yield $piece;
            }
        } catch (RuntimeException $error) {
            Log::exception($error);

            return;
        }

        if ($sent !== $this->size) {
            Log::exception(new RuntimeException("A stored file holds {$sent} bytes, and {$this->size} were kept."));
        }
    }
}
