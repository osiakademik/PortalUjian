<?php

use App\Http\Controllers\Api\ParticipantSyncController;
use Illuminate\Support\Facades\Route;

Route::post('/participants/sync', [ParticipantSyncController::class, 'sync'])
    ->middleware(['no.store', 'throttle:participant-sync', 'exam.sync'])
    ->name('api.participants.sync');
