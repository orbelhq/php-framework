<?php

declare(strict_types=1);

namespace Accounts\Notes\Application;

use Accounts\Notes\Domain\Tag;
use Orbel\Domain\ListOf;
use Orbel\Validation\Length;

final class WriteTaggedNoteInput
{
    #[Length(1, 200)]
    public string $text;

    /** @var list<Tag> */
    #[ListOf(Tag::class)]
    public array $tags = [];
}
