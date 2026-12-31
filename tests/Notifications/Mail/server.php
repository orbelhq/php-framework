<?php

declare(strict_types=1);

namespace Orbel\Tests\Notifications\Mail;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

Session::open((string) getenv('FOLDER'), (string) getenv('KIND'))
    ->answer([(string) getenv('COMMAND') => (string) getenv('ANSWER')]);
