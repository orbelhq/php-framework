<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Composer\InstalledVersions;

/**
 * The version of Orbel that Composer installed.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Version
{
    private const string PACKAGE = 'orbel/framework';

    public static function ofCore(): string
    {
        return InstalledVersions::isInstalled(self::PACKAGE)
            ? (string) InstalledVersions::getPrettyVersion(self::PACKAGE)
            : 'unknown';
    }
}
