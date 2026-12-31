<?php

declare(strict_types=1);

namespace Orbel\Observability\Export;

/** @internal */
final readonly class ServiceResource
{
    public function __construct(
        public string $name = 'app',
        public string $version = 'dev',
        public string $environment = 'production',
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
