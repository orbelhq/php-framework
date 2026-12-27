<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use LogicException;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use Orbel\Routing\Group;
use Orbel\Routing\Route;

/**
 * A folder of `src/`, and the entry that answers from each version on.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ServedDomain
{
    private const string UNSERVED = '%1$s has a controller that nothing serves: write its routes in '
        . 'src/%1$s/%2$sRoutes.php, or its module in src/%1$s/%2$sModule.php.';

    /** @var array<int, Entry> by version */
    public array $entries;

    /**
     * @param string $folder that of the domain
     *
     * @throws LogicException when a file would be left out without a word
     */
    public function __construct(string $folder)
    {
        $entries = [];

        foreach (Files::matching($folder . '/*.php') as $file) {
            $entry = Entry::of(sprintf('App\%s\%s', basename($folder), basename($file, '.php')));

            if ($entry !== null) {
                $entries[$entry->version] = $entry->over($entries[$entry->version] ?? null);
            }
        }

        $this->entries = $entries === [] ? self::silent($folder) : $entries;
    }

    /**
     * Opens the domain once, and gives its routes in each version, none before its first entry.
     *
     * @param list<int> $versions
     *
     * @return array<int, list<Route|Group>>
     */
    public function open(Application $app, array $versions): array
    {
        $served = [];
        $routes = [];

        foreach ($versions as $version) {
            $routes = ($this->entries[$version] ?? null)?->routes($app) ?? $routes;
            $served[$version] = $routes;
        }

        return $served;
    }

    /**
     * No entry, for a folder that answers no request.
     *
     * @return array{}
     */
    private static function silent(string $folder): array
    {
        foreach (Folders::files($folder) as $file) {
            if (str_ends_with($file, 'Controller.php')) {
                $model = basename($file, 'Controller.php');

                throw new LogicException(sprintf(self::UNSERVED, basename($folder), $model));
            }
        }

        return [];
    }
}
