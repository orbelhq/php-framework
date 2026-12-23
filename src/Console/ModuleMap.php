<?php

declare(strict_types=1);

namespace Orbel\Console;

/**
 * The map of the modules of a project, `orbel.modules` in its `phpstan.neon.dist`, and its pure namespaces,
 * `orbel.pure`: the only settings of PHPStan that `orbel check` reads from the project. Naming the file leaves a local
 * `phpstan.neon` out. They are read once, the first time one is asked for.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class ModuleMap
{
    private const array COMMAND = [
        PHP_BINARY, 'vendor/bin/phpstan', 'dump-parameters', '--configuration=phpstan.neon.dist', '--json',
    ];

    private const string UNREAD = 'orbel.modules cannot be read. ';

    private const string SHAPE = 'It names each module with the list of the modules it may use.';

    /** @var array<mixed>|string|null what PHPStan resolves, or what it printed when it could not */
    private array|string|null $parameters = null;

    public function __construct(private readonly ProcessRunner $runner) {}

    /**
     * @return array<string, list<string>>|string each module with the modules it may use, or why it cannot be read
     */
    public function read(): array|string
    {
        $parameters = $this->parameters();

        if (is_string($parameters)) {
            return self::UNREAD . $parameters;
        }

        $modules = self::at(self::at($parameters, 'orbel'), 'modules');
        $map = self::map($modules);

        return $map === $modules ? $map : self::UNREAD . self::SHAPE;
    }

    /**
     * The namespaces that use nothing but themselves and PHP; none when the settings cannot be read.
     *
     * @return list<string>
     */
    public function pure(): array
    {
        $pure = self::at(self::at($this->parameters(), 'orbel'), 'pure');

        return array_values(array_filter((array) $pure, is_string(...)));
    }

    /**
     * @return array<mixed>|string the parameters that PHPStan resolves, or what it printed when it could not
     */
    private function parameters(): array|string
    {
        return $this->parameters ??= $this->dumped();
    }

    /**
     * @return array<mixed>|string
     */
    private function dumped(): array|string
    {
        $dump = $this->runner->capture(self::COMMAND);
        $start = strpos($dump['output'], '{');
        $parameters = json_decode(substr($dump['output'], (int) $start), true);

        return is_array($parameters) ? $parameters : $dump['output'];
    }

    /**
     * The value under this key, or null when there is none.
     */
    private static function at(mixed $value, string $key): mixed
    {
        return is_array($value) ? $value[$key] ?? null : null;
    }

    /**
     * The names, each with its list of names, that the map holds: the map itself when it has nothing else.
     *
     * @return array<string, list<string>>
     */
    private static function map(mixed $modules): array
    {
        $listed = is_array($modules) ? $modules : [];
        $names = static fn(mixed $uses): array => array_values(array_filter((array) $uses, is_string(...)));

        return array_map($names, array_filter($listed, is_string(...), ARRAY_FILTER_USE_KEY));
    }
}
