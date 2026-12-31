<?php

declare(strict_types=1);

namespace Orbel\Tests\Notifications\Mail;

use RuntimeException;

/** The server side of one connection. It prints its address, then each command that it receives. */
final class Session
{
    /** @param resource $client */
    private function __construct(private readonly mixed $client, private readonly string $kind) {}

    /** @param string $kind `tls` from the first byte, `starttls`, `clear` when it cannot encrypt, or `silent` */
    public static function open(string $folder, string $kind): self
    {
        $certificate = ['local_cert' => "{$folder}/authority.pem", 'local_pk' => "{$folder}/key.pem"];
        $context = stream_context_create(['ssl' => $certificate]);
        $server = stream_socket_server('tcp://127.0.0.1:0', context: $context);
        $server !== false || throw new RuntimeException('No port.');
        echo stream_socket_get_name($server, remote: false), "\n";
        $client = stream_socket_accept($server, 10);

        return new self($client !== false ? $client : throw new RuntimeException('Nobody came.'), $kind);
    }

    /** @return bool false when the client does not trust the certificate */
    private function encrypt(): bool
    {
        set_error_handler(static fn(): bool => true, E_WARNING);

        try {
            return stream_socket_enable_crypto($this->client, true, STREAM_CRYPTO_METHOD_TLS_SERVER) === true;
        } finally {
            restore_error_handler();
        }
    }

    /** @param array<string, string> $answers each command that has another answer than the usual one */
    public function answer(array $answers): void
    {
        if ($this->kind === 'tls' && !$this->encrypt()) {
            return;
        }

        if ($this->kind !== 'silent') {
            $this->say('220 ready');
        }

        $this->obey($answers + [
            'EHLO' => $this->kind === 'starttls' ? "250-STARTTLS\r\n250 AUTH PLAIN" : '250 AUTH PLAIN',
            'STAR' => '220 go',
            'AUTH' => '235 welcome',
            'DATA' => '250 kept',
        ]);
    }

    /** @param array<string, string> $answers */
    private function obey(array $answers): void
    {
        while (!feof($this->client)) {
            $line = (string) fgets($this->client);
            echo trim($line), "\n";
            $command = strtoupper(substr($line, 0, 4));
            $this->readWhatFollows($command);
            $this->say($answers[$command] ?? '250 fine');

            if ($command === 'STAR') {
                $this->encrypt();
            }
        }
    }

    private function readWhatFollows(string $command): void
    {
        if ($command === 'AUTH') {
            $this->say('334 ');
            echo fgets($this->client);
        } elseif ($command === 'DATA') {
            $this->say('354 write');
            $this->readMessage();
        }
    }

    private function readMessage(): void
    {
        do {
            $line = (string) fgets($this->client);
            echo rtrim($line), "\n";
        } while ($line !== ".\r\n" && $line !== '');
    }

    private function say(string $sentence): void
    {
        fwrite($this->client, "{$sentence}\r\n");
    }
}
