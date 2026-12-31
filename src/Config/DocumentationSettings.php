<?php

declare(strict_types=1);

namespace Orbel\Config;

use InvalidArgumentException;

/**
 * What the documentation of the API says of the service, and who reads it.
 *
 * @internal
 */
final readonly class DocumentationSettings
{
    public function __construct(private SettingValues $values) {}

    /** Closed until somebody opens it. */
    public function isPublic(): bool
    {
        $given = $this->values->text(SettingName::OpenApi, 'off');

        return match ($given) {
            'public' => true,
            'off' => false,
            default => throw new InvalidArgumentException("OPENAPI is off or public, not \"{$given}\" (P2)."),
        };
    }
}
