<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Body;

use Orbel\Files\ReceivedFile;
use stdClass;

/** @internal */
final readonly class ReceivedBody
{
    /**
     * @param stdClass $fields as the caller names them
     * @param iterable<string> $content the same for two bodies that say the same thing
     * @param list<ReceivedFile> $files the ones that these fields hold
     */
    public function __construct(public stdClass $fields, public iterable $content, public array $files = []) {}
}
