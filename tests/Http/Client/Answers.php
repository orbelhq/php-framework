<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client;

use Closure;
use Orbel\Http\Client\ServiceFailed;
use Orbel\Http\Client\ServiceUnavailable;
use RuntimeException;

/** An address of the service that answers with one status after the other. */
final readonly class Answers
{
    public string $url;

    private string $calls;

    /** @param string $statuses such as `503-200`: the last one is for all the calls that follow */
    public function __construct(string $statuses)
    {
        $name = bin2hex(random_bytes(8));
        $this->url = Service::url("/answers/{$name}/{$statuses}");
        $this->calls = sys_get_temp_dir() . "/orbel-calls-{$name}";
    }

    public function count(): int
    {
        clearstatcache();

        return is_file($this->calls) ? (int) filesize($this->calls) : 0;
    }

    /** @param Closure(): mixed $call */
    public static function failureOf(Closure $call): ServiceFailed|ServiceUnavailable
    {
        try {
            $call();
        } catch (ServiceFailed|ServiceUnavailable $error) {
            return $error;
        }

        throw new RuntimeException('The call did not fail.');
    }
}
