<?php

declare(strict_types=1);

namespace Orbel\Files;

/** @internal */
final class FileName
{
    private const int MOST_CHARACTERS = 200;

    /** What a person can read of the name that the caller gave: neither a folder nor an invisible character. */
    public static function of(string $given): string
    {
        $last = array_last(explode('/', str_replace('\\', '/', mb_scrub($given, 'UTF-8'))));
        $visible = mb_trim((string) preg_replace('/\p{C}/u', '', $last));

        return $visible === '' ? 'file' : mb_substr($visible, 0, self::MOST_CHARACTERS);
    }
}
