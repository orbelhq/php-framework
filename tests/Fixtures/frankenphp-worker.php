<?php

declare(strict_types=1);

/*
 * What FrankenPHP defines in worker mode, for a test in its own process: PHP defines it nowhere else.
 */

namespace FrankenPHP {
    use RuntimeException;

    class RequestBodyException extends RuntimeException {}
}

namespace {
    use FrankenPHP\RequestBodyException;
    use Orbel\Tests\Fixtures\FrankenPhp;

    $_SERVER['FRANKENPHP_WORKER'] = '1';

    /**
     * @param callable(): void $handler
     */
    function frankenphp_handle_request(callable $handler): bool
    {
        ++FrankenPhp::$requests;

        if (in_array(FrankenPhp::$requests, FrankenPhp::$cutShort, true)) {
            throw new RequestBodyException('Request body incomplete');
        }

        $handler();

        return array_shift(FrankenPhp::$keepRunning) ?? true;
    }
}
