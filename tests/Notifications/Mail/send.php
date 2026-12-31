<?php

declare(strict_types=1);

namespace Orbel\Tests\Notifications\Mail;

use Orbel\Http\Client\CallTime;
use Orbel\Http\Client\JobCalls;
use Orbel\Http\Client\ServiceFailed;
use Orbel\Http\Client\ServiceUnavailable;
use Orbel\Notifications\EmailMessage;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

try {
    $jobCalls = new JobCalls();
    $client = MailServer::client((string) getenv('EMAIL_URL'), new CallTime(), $jobCalls);
    $jobCalls->during('job 1', static fn() => $client->send(new EmailMessage('ada@example.com', 'Bread', 'Hello')));
    echo 'sent';
} catch (ServiceFailed|ServiceUnavailable $error) {
    $end = $error instanceof ServiceFailed && $error->isForGood ? ' for good' : '';
    echo $error::class, $end, ': ', $error->getMessage();
}
