<?php

declare(strict_types=1);

namespace Orbel\Security;

use InvalidArgumentException;
use SensitiveParameter;

/** Who signs in, on which device, and the password that replaces a temporary one. */
final readonly class SessionStart
{
    private const int LONGEST_DEVICE_NAME = 100;

    public function __construct(
        public string $userId,
        public string $deviceName = '',
        #[SensitiveParameter]
        public ?string $newPasswordHash = null,
    ) {
        if ($userId === '') {
            throw new InvalidArgumentException('A session needs the identifier of its user (J38).');
        }

        if (mb_strlen($deviceName, 'UTF-8') > self::LONGEST_DEVICE_NAME) {
            throw new InvalidArgumentException(
                'A device name has 100 characters at most. Write #[Length(0, 100)] on its field (J15).',
            );
        }
    }
}
