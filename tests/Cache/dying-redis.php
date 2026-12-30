<?php

declare(strict_types=1);

$address = 'tcp://' . getenv('ADDRESS');
$shortQueue = stream_context_create(['socket' => ['backlog' => 1]]);
$server = stream_socket_server($address, context: $shortQueue);
echo "ready\n";
$client = $server === false ? false : stream_socket_accept($server);

if ($server === false || $client === false) {
    exit(1);
}

fread($client, 1_000);
fwrite($client, "+OK\r\n");

$waiting = [];

if (getenv('END') === 'leaves') {
    fclose($server);
} else {
    // Linux lets nobody else in once the queue is full.
    foreach (range(1, 5) as $number) {
        $waiting[$number] = stream_socket_client($address, flags: STREAM_CLIENT_ASYNC_CONNECT);
    }
}

fclose($client);
sleep(15);
