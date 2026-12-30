<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Library;

final class MarkChapterInput
{
    public int $chapter;

    public string $note = '';

    public ?BookmarkInput $bookmark = null;
}
