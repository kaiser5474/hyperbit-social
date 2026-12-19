<?php

use App\Http\Controllers\Api\V1\ChannelController;
use App\Http\Controllers\Api\V1\CommentController;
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

    // Comments on a HyperBit post's published channel (uses stored platform_post_id)
    Route::get('/posts/{postId}/channels/{channelId}/comments', [CommentController::class, 'indexForPostChannel'])
        ->whereNumber(['postId', 'channelId'])
        ->name('api.v1.posts.channels.comments.index');
    Route::post('/posts/{postId}/channels/{channelId}/comments', [CommentController::class, 'storeForPostChannel'])
        ->whereNumber(['postId', 'channelId'])
        ->name('api.v1.posts.channels.comments.store');
    Route::post('/posts/{postId}/channels/{channelId}/comments/{commentId}/replies', [CommentController::class, 'replyForPostChannel'])
        ->whereNumber(['postId', 'channelId'])
        ->name('api.v1.posts.channels.comments.replies');

    // Comments by channel + remote platform post/media ID (no HyperBit post required)
    Route::get('/channels/{channelId}/posts/{platformPostId}/comments', [CommentController::class, 'indexForChannelPost'])
        ->whereNumber('channelId')
        ->where('platformPostId', '[A-Za-z0-9_.-]+')
        ->name('api.v1.channels.posts.comments.index');
    Route::post('/channels/{channelId}/posts/{platformPostId}/comments', [CommentController::class, 'storeForChannelPost'])
        ->whereNumber('channelId')
        ->where('platformPostId', '[A-Za-z0-9_.-]+')
        ->name('api.v1.channels.posts.comments.store');
    Route::post('/channels/{channelId}/comments/{commentId}/replies', [CommentController::class, 'replyForChannel'])
        ->whereNumber('channelId')
        ->where('commentId', '[A-Za-z0-9_.-]+')
        ->name('api.v1.channels.comments.replies');
});
