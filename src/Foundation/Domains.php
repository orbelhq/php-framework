<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use LogicException;
use Orbel\Filesystem\Files;

/**
 * The domains of a project, that Orbel finds and serves: the folders of `src/`, in the order of their names.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Domains
{
    /** @var list<ServedDomain> */
    private array $all;

    /**
     * @param string $project its folder
     *
     * @throws LogicException when a file would be left out without a word
     */
    public function __construct(string $project)
    {
        $domains = [];

        foreach (array_filter(Files::matching($project . '/src/*'), is_dir(...)) as $folder) {
            $domains[] = new ServedDomain($folder);
        }

        $this->all = $domains;
    }

    /**
     * Serves each domain in the versions that the API opened, or in version 1 alone.
     */
    public function serve(Application $app): void
    {
        if ($app->router->versions === []) {
            $app->versions(1);
        }

        $versions = array_keys($app->router->versions);

        foreach ($this->all as $domain) {
            foreach ($domain->open($app, $versions) as $version => $routes) {
                $app->router->add($routes, $version);
            }
        }
    }

    /**
     * The entries of the versions that the API did not open.
     *
     * @return list<string>
     */
    public function pending(Application $app): array
    {
        $entries = array_merge(...array_column($this->all, 'entries'));
        $isPending = static fn(Entry $entry): bool => !array_key_exists($entry->version, $app->router->versions);

        return array_column(array_filter($entries, $isPending), 'class');
    }
}
