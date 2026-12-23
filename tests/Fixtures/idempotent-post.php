<?php

declare(strict_types=1);

/*
 * One of the clients that send the same `POST` at once: php idempotent-post.php <DATABASE_URL> <start>. It tries again
 * while the first request runs, and ends with 0 when it gets the answer of the first one.
 */

use Orbel\Database\Database;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\IdempotentNotes;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

[, $url, $start] = array_filter((array) ($_SERVER['argv'] ?? []), is_string(...));
$app = IdempotentNotes::on(Database::open($url, ''), static fn() => usleep(20_000));
$client = new TestClient($app);
time_sleep_until(max(microtime(true) + 0.001, (float) $start));

do {
    $answer = $client->post('/notes', headers: ['Idempotency-Key' => 'one-order']);
} while ($answer->status() === 409);

exit($answer->status() === 201 && $answer->header('Location') === '/notes/1' ? 0 : 1);
