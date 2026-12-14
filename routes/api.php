<?php

use App\Http\Controllers\Api\V1\EventsController;
use App\Http\Controllers\Api\V1\OccurrencesController;
use App\Http\Controllers\Api\V1\RosterController;
use Illuminate\Support\Facades\Route;

// The public read API. v1 only ever grows: changes add to it, never alter or remove.
Route::prefix('v1')->name('api.v1.')->middleware(['throttle:api', 'cache.headers:public;max_age=60'])->group(function () {
    Route::get('events', [EventsController::class, 'index'])->name('events.index');
    // API consumers keep plain IDs; the web pages' slugs aren't for them.
    Route::get('events/{event:id}', [EventsController::class, 'show'])->whereNumber('event')->name('events.show');
    Route::get('occurrences', [OccurrencesController::class, 'index'])->name('occurrences.index');
    Route::get('occurrences/{occurrence}', [OccurrencesController::class, 'show'])->whereNumber('occurrence')->name('occurrences.show');
    Route::get('occurrences/{occurrence}/roster', [RosterController::class, 'index'])->whereNumber('occurrence')->name('occurrences.roster.index');
});
