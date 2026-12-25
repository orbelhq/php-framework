<?php

declare(strict_types=1);

// Passes the bytes of each client to the server of RELAYED_SERVER, and back. It writes the port it listens on.

$listener = stream_socket_server('tcp://127.0.0.1:0');
$address = $listener === false ? exit(1) : (string) stream_socket_get_name($listener, false);
echo substr($address, (int) strrpos($address, ':') + 1), "\n";
$ways = [];

do {
    $ready = [$listener, ...array_column($ways, 0)];
    $none = null;
    $count = stream_select($ready, $none, $none, null);
    $client = in_array($listener, $ready, true) ? stream_socket_accept($listener) : false;
    $server = $client === false ? false : stream_socket_client('tcp://' . getenv('RELAYED_SERVER'));

    if ($client !== false && $server !== false) {
        array_push($ways, [$client, $server], [$server, $client]);
    }

    foreach ($ways as $way => [$from, $to]) {
        if (in_array($from, $ready, true)) {
            fwrite($to, (string) fread($from, 65_536));
        }

        if (feof($from)) {
            stream_socket_shutdown($to, STREAM_SHUT_WR);
            unset($ways[$way]);
        }
    }
} while ($count !== false);
