<?php

declare(strict_types=1);

$path = $_SERVER['PATH_INFO'] ?? $_SERVER['REQUEST_URI'] ?? '';
$path = is_string($path) ? $path : '';

if (preg_match('#\A/status/(\d+)#', $path, $status) === 1) {
    http_response_code((int) $status[1]);
}

if (str_starts_with($path, '/moved')) {
    header('Location: /status/204', response_code: 307);
}

if (preg_match('#\A/bytes/(\d+)#', $path, $length) === 1) {
    echo str_repeat('a', (int) $length[1]);

    return;
}

if (str_starts_with($path, '/text')) {
    echo 'It works';

    return;
}

header('X-Shelf: a', replace: false);
header('X-Shelf: b', replace: false);
header('Content-Type: application/json');

echo json_encode([
    'method' => $_SERVER['REQUEST_METHOD'] ?? '',
    'url' => $_SERVER['REQUEST_URI'] ?? '',
    'headers' => array_change_key_case(getallheaders()),
    'body' => file_get_contents('php://input'),
], JSON_THROW_ON_ERROR);
