<?php

declare(strict_types=1);

namespace Orbel\Filesystem;

/**
 * A path of this machine that a setting names.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class LocalPath
{
    /** A path that starts from a folder: neither `/srv`, `\srv` nor `C:\srv`. */
    private const string RELATIVE = '#^(?![a-z]:)[^/\\\\]#i';

    /**
     * The path, from the folder when it is relative; null when it is a URL or another stream (`data:`, `php://`...),
     * a path of a network share (`//host/share`), or one with a NUL byte or a `..` that climbs out of a folder. A file
     * function would otherwise open a URL.
     *
     * @psalm-taint-escape file
     * @psalm-taint-escape ssrf
     * @psalm-taint-escape url_path
     * @psalm-taint-escape url_component
     */
    public static function of(string $path, string $folder): ?string
    {
        if (!self::isLocal($path)) {
            return null;
        }

        $isRelative = $folder !== '' && preg_match(self::RELATIVE, $path) === 1;

        return $isRelative ? rtrim($folder, '/\\') . '/' . $path : $path;
    }

    private static function isLocal(string $path): bool
    {
        $segments = explode('/', str_replace('\\', '/', $path));
        $isElsewhere = preg_match('#^([a-z][a-z0-9+.-]+:|[/\\\\]{2})#i', $path) === 1;

        return !$isElsewhere && !str_contains($path, "\0") && !in_array('..', $segments, true);
    }
}
