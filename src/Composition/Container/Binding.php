<?php

declare(strict_types=1);

namespace Orbel\Composition\Container;

use LogicException;
use Orbel\Config\Settings;

/**
 * The end of a line of `Bindings.php`.
 *
 * @internal
 */
final readonly class Binding
{
    /**
     * @param ?string $setting null when the same class always serves
     * @param non-empty-array<class-string> $classes by word of the setting
     */
    private function __construct(private ?string $setting, public array $classes) {}

    /** @param class-string $class */
    public static function to(string $class): self
    {
        return new self(null, [$class]);
    }

    /** @param array<class-string> $classes */
    public static function bySetting(string $setting, array $classes): self
    {
        if ($classes === [] || array_filter(array_keys($classes), is_int(...)) !== []) {
            throw new LogicException(
                "bySetting('{$setting}', …) gives a class to each word, such as 'stripe' => StripeGateway::class (I4).",
            );
        }

        return new self($setting, $classes);
    }

    /** @return class-string */
    public function classFor(Settings $settings): string
    {
        return $this->setting === null
            ? array_first($this->classes)
            : $this->classes[$settings->text($this->setting)] ?? throw new LogicException(
                "{$this->setting} is wrong. Write one of these words: "
                . implode(', ', array_keys($this->classes)) . ' (P2).',
            );
    }
}
