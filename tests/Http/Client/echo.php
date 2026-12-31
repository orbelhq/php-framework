<?php

declare(strict_types=1);

$path = $_SERVER['PATH_INFO'] ?? $_SERVER['REQUEST_URI'] ?? '';
$path = is_string($path) ? $path : '';

if (preg_match('#\A/status/(\d+)#', $path, $status) === 1) {
    http_response_code((int) $status[1]);
}

if (preg_match('#\A/answers/(\w+)/([\d-]+)#', $path, $answers) === 1) {
    $calls = sys_get_temp_dir() . "/orbel-calls-{$answers[1]}";
    file_put_contents($calls, 'x', FILE_APPEND);
    $statuses = explode('-', $answers[2]);
    http_response_code((int) ($statuses[(int) filesize($calls) - 1] ?? array_last($statuses)));
}

if (str_starts_with($path, '/slow')) {
    sleep(3);
}

if (str_ends_with($path, '/unfinished')) {
    echo 'a';
    flush();
    sleep(2);
}

if (str_starts_with($path, '/moved')) {
    header('Location: /status/204', response_code: 307);
}

if (preg_match('#/bytes/(\d+)#', $path, $length) === 1) {
    echo str_repeat('a', (int) $length[1]);

    return;
}

if (str_starts_with($path, '/text')) {
    echo 'It works';

    return;
}

$uploads = array_filter(array_column($_FILES, 'tmp_name'), is_string(...));

header('X-Shelf: a', replace: false);
header('X-Shelf: b', replace: false);
header('Content-Type: application/json');

echo json_encode([
    'method' => $_SERVER['REQUEST_METHOD'] ?? '',
    'url' => $_SERVER['REQUEST_URI'] ?? '',
    'headers' => array_change_key_case(getallheaders()),
    'body' => file_get_contents('php://input'),
    'form' => $_POST,
    'files' => [
        'fields' => array_keys($_FILES),
        'types' => array_column($_FILES, 'type', 'name'),
        'contents' => array_map(file_get_contents(...), $uploads),
    ],
], JSON_THROW_ON_ERROR);
