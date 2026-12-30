<?php

declare(strict_types=1);

/** It answers one program, and has no place left. */
$server = stream_socket_server('tcp://' . getenv('ADDRESS'));
echo "ready\n";
$client = $server === false ? false : stream_socket_accept($server);

while ($client !== false && !feof($client)) {
    $line = (string) fgets($client);

    if (str_starts_with($line, 'get ')) {
        fwrite($client, "END\r\n");
    } elseif (str_starts_with($line, 'delete ')) {
        fwrite($client, "DELETED\r\n");
        echo "removed\n";
    } elseif (str_starts_with($line, 'set ')) {
        fgets($client);
        fwrite($client, "SERVER_ERROR out of memory storing object\r\n");
    }
}
