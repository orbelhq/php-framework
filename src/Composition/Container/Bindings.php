<?php

declare(strict_types=1);

namespace Orbel\Composition\Container;

use LogicException;
use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\Config\Settings;

/**
 * The lines of the files `Bindings.php` of a project.
 *
 * @internal
 */
final class Bindings
{
    /** `Bind::interface(…)` begins an instruction, so a line finds here the file that is open. */
    private static ?self $open = null;

    /** @var array<class-string, ?Binding> by interface, null until the end of its line */
    private array $lines = [];

    private string $domain = '';

    private function __construct(private readonly ProjectFolder $project, private readonly Settings $settings) {}

    public static function of(ProjectFolder $project, Settings $settings): self
    {
        $bindings = new self($project, $settings);

        foreach ($project->bindingFiles() as $domain => $file) {
            $bindings->read($domain, $file);
        }

        return $bindings;
    }

    private function read(string $domain, string $file): void
    {
        $this->domain = $domain;
        self::$open = $this;

        try {
            (static fn(): mixed => require $file)();
        } finally {
            self::$open = null;
        }

        $unfinished = array_search(null, $this->lines, true);

        if ($unfinished !== false) {
            throw new LogicException(
                "{$file}: Bind::interface({$unfinished}) has no class. Add ->to(…) or ->bySetting(…) (I4).",
            );
        }
    }

    public static function opened(): self
    {
        return self::$open ?? throw new LogicException(
            'Bind is for the file src/<Domain>/Infrastructure/Bindings.php. The core reads it at the start (I1).',
        );
    }

    /** @param class-string $contract */
    public function begin(string $contract): void
    {
        if (!interface_exists($contract) || $this->project->domainOf($contract) !== $this->domain) {
            throw new LogicException("{$contract} is not an interface of src/{$this->domain} (I4).");
        }

        if (array_key_exists($contract, $this->lines)) {
            throw self::twoLines($contract);
        }

        $this->lines[$contract] = null;
    }

    /** @param class-string $contract */
    public function finish(string $contract, Binding $binding): void
    {
        if (isset($this->lines[$contract])) {
            throw self::twoLines($contract);
        }

        $wrong = array_diff($binding->classes, $this->project->implementations($contract));

        if ($wrong !== []) {
            throw new LogicException(
                array_first($wrong) . " is not a class of src/{$this->domain}/Infrastructure that implements "
                . "{$contract} (I4).",
            );
        }

        $this->lines[$contract] = $binding;
    }

    private static function twoLines(string $contract): LogicException
    {
        return new LogicException("Two lines bind {$contract}. Keep one (I4).");
    }

    /**
     * @param class-string $contract
     * @return ?class-string null when no line names this interface
     */
    public function classFor(string $contract): ?string
    {
        return ($this->lines[$contract] ?? null)?->classFor($this->settings);
    }
}
