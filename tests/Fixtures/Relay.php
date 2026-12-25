<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use RuntimeException;

/**
 * A server between a client and the real one, in a process of its own. Stopped, it is a server that is frozen: the
 * network still takes what the client sends, and nothing answers.
 */
final class Relay
{
    /** @var resource|closed-resource */
    private $process;

    public readonly int $port;

    /**
     * @param string $server the address of the real one, `host:port`
     */
    public function __construct(string $server)
    {
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/relay-of-a-server.php'],
            [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            env_vars: ['RELAYED_SERVER' => $server],
        );
        $port = isset($pipes[1]) ? fgets($pipes[1]) : false;

        if ($process === false || $port === false) {
            throw new RuntimeException('The relay did not start.');
        }

        $this->process = $process;
        $this->port = (int) $port;
    }

    public function freeze(): void
    {
        $this->signal(SIGSTOP);
    }

    public function thaw(): void
    {
        $this->signal(SIGCONT);
    }

    public function stop(): void
    {
        $this->signal(SIGKILL);

        if (is_resource($this->process)) {
            proc_close($this->process);
        }
    }

    private function signal(int $number): void
    {
        if (is_resource($this->process)) {
            proc_terminate($this->process, $number);
        }
    }
}
