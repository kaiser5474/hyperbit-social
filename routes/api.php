<?php

use App\Http\Controllers\Api\V1\ChannelController;
use App\Http\Controllers\Api\V1\PostController;
use App\Http\Controllers\Api\V1\VersionController;
use App\Http\Controllers\DataDeletionController;
use App\Http\Middleware\AuthenticateApiToken;
use Illuminate\Support\Facades\Route;

// Meta data deletion callback
Route::post('/meta/data-deletion', [DataDeletionController::class, 'callback'])
    ->middleware('throttle:30,1')
    ->name('api.meta.data-deletion');

// API v1 endpoints
Route::prefix('v1')->middleware([AuthenticateApiToken::class, 'throttle:60,1'])->group(function () {
    Route::get('/version', VersionController::class)->name('api.v1.version');

    Route::get('/channels', [ChannelController::class, 'index'])->name('api.v1.channels.index');

    Route::post('/posts', [PostController::class, 'store'])->name('api.v1.posts.store');
    Route::get('/posts/{id}', [PostController::class, 'show'])->name('api.v1.posts.show');
    Route::match(['put', 'patch'], '/posts/{id}', [PostController::class, 'update'])->name('api.v1.posts.update');
    Route::delete('/posts/{id}', [PostController::class, 'destroy'])->name('api.v1.posts.destroy');
});
