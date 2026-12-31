<?php

declare(strict_types=1);

namespace Orbel\Notifications\Push;

use LogicException;
use Orbel\Domain\ShortName;
use Orbel\Domain\SnakeCase;

/**
 * The companies that carry the pushes, by the name that a device gives: `ApnsPush` is `apns` (B33).
 *
 * @internal
 */
final readonly class PushCompanies
{
    private const string END = 'Push';

    /** @param non-empty-array<string, class-string> $byName */
    private function __construct(public array $byName) {}

    /** @param non-empty-list<class-string> $companies */
    public static function of(array $companies): self
    {
        $names = array_map(self::nameOf(...), $companies);

        return count(array_unique($names)) === count($names)
            ? new self(array_combine($names, $companies))
            : throw new LogicException(
                'Two classes of Channel::push() have the same name for the devices: ' . implode(', ', $names)
                . '. Rename one (B33).',
            );
    }

    /** @param class-string $company */
    private static function nameOf(string $company): string
    {
        $name = ShortName::of($company);

        return SnakeCase::of($name === self::END ? $name : preg_replace('/' . self::END . '\z/', '', $name) ?? $name);
    }

    /** @return ?string null when the project does not have this company, or when the device does not choose */
    public function chosenBy(?string $provider): ?string
    {
        $names = array_keys($this->byName);

        return match (true) {
            $provider === null && count($names) === 1 => $names[0],
            in_array($provider, $names, strict: true) => $provider,
            default => null,
        };
    }
}
