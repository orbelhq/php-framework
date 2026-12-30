<?php

declare(strict_types=1);

namespace Witness\Trials\EntryPoints;

use Orbel\Routing\Route;
use Witness\Trials\Application\CountNote;
use Witness\Trials\Application\Fail;
use Witness\Trials\Application\Pause;
use Witness\Trials\Application\PrivateRemark;
use Witness\Trials\Application\ReceiveContact;
use Witness\Trials\Application\Remark;
use Witness\Trials\Application\StartExport;
use Witness\Trials\Application\TrialQueries;
use Witness\Trials\Application\WriteLibraryMessage;

Route::post('/v1/failures', Fail::class)->public();
Route::get('/v1/unwritable-answers', TrialQueries::class, 'getUnwritable')->public();
Route::get('/v1/pauses/{seconds}', TrialQueries::class, 'getPause')->public();
Route::post('/v1/pauses', Pause::class, 204)->public()->outsideTransaction();
Route::get('/v1/long-pauses/{seconds}', TrialQueries::class, 'getPause')->public()->timeout('40 seconds');
Route::post('/v1/note-counts', CountNote::class)->public()->maxBody('5 MB');
Route::post('/v1/remarks', Remark::class)->public();
Route::post('/v1/private-remarks', PrivateRemark::class)->public();
Route::post('/v1/library-messages', WriteLibraryMessage::class, 204)->public();

Route::post('/v1/invitations', ReceiveContact::class, 204)->public()->limit('3 per hour', per: 'contact');
Route::post('/v1/guesses', ReceiveContact::class, 204)->public()->limit('3 per hour', per: ['contact', 'ip']);
Route::post('/v1/exports', StartExport::class, 204)->public()->limit('3 per hour');
