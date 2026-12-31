<?php

declare(strict_types=1);

namespace Orbel\Config;

use SensitiveParameter;

/**
 * A bucket of S3, of R2 or of a compatible service, and the key that opens it (B47).
 *
 * @internal
 */
final readonly class S3Settings
{
    /** @param string $region `auto` for R2 */
    public function __construct(
        public string $url,
        public string $region,
        public string $bucket,
        public string $accessKeyId,
        #[SensitiveParameter]
        public string $secretAccessKey,
    ) {}
}
