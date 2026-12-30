<?php

declare(strict_types=1);

use Accounts\Secrets\Application\DecryptText;
use Accounts\Secrets\Application\EncryptText;
use Orbel\Routing\Route;

Route::post('/v1/encryptions', EncryptText::class)->public();
Route::post('/v1/decryptions', DecryptText::class)->public();
