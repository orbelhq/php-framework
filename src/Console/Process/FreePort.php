<?php

declare(strict_types=1);

namespace Orbel\Console\Process;

use RuntimeException;

/**
 * Two servers can open the same port on Linux: each one would then receive a part of the calls, in silence.
 *
 * @internal
 */
final class FreePort
{
    /**
     * @param string $address such as `127.0.0.1:9464`
     * @param string $setting the one to change
     */
    public static function check(string $address, string $setting): void
    {
        $reason = '';
        set_error_handler(static fn(): bool => true, E_WARNING);

        try {
            $socket = stream_socket_server("tcp://{$address}", $code, $reason);
        } finally {
            restore_error_handler();
        }

        if ($socket === false) {
            throw new RuntimeException("The server cannot listen at {$address}: {$reason}. Change {$setting}.");
        }

        fclose($socket);
    }
}
