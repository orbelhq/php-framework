<?php

declare(strict_types=1);

namespace Orbel\Observability;

/** @internal */
final readonly class ServiceResource
{
    public function __construct(
        private string $name = 'app',
        private string $version = 'dev',
        private string $environment = 'production',
    ) {}

    /** @return array<string, string> */
    public function fields(): array
    {
        return [
            'service.name' => $this->name,
            'service.version' => $this->version,
            'deployment.environment.name' => $this->environment,
        ];
    }
}
