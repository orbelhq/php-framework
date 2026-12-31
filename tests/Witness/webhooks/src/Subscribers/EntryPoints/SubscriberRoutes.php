<?php

declare(strict_types=1);

use Market\Subscribers\Application\AddSubscriber;
use Market\Subscribers\Application\PublishAnnouncement;
use Market\Subscribers\Application\RenewSecret;
use Market\Subscribers\Application\ShowSecret;
use Market\Subscribers\Application\SubscriberQueries;
use Orbel\Routing\Route;

Route::post('/v1/subscribers', AddSubscriber::class, 201)->public();
Route::get('/v1/subscribers/{subscriberId}', SubscriberQueries::class, 'getSubscriber')->public();
Route::post('/v1/subscribers/{subscriberId}/show-secret', ShowSecret::class, 200)->public();
Route::post('/v1/subscribers/{subscriberId}/renew-secret', RenewSecret::class, 204)->public();
Route::post('/v1/announcements', PublishAnnouncement::class, 204)->public();
