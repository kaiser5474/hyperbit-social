<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Use Schedule::call + Artisan::call (in-process) instead of Schedule::command.
// Schedule::command spawns a Symfony Process via proc_open, which Hostinger shared
// hosting disables. withoutOverlapping requires ->name() on callback events.
Schedule::call(function () {
    Artisan::call('posts:publish-due');

    Log::info('posts:publish-due finished', [
        'output' => trim(Artisan::output()),
    ]);
})->name('posts:publish-due')
    ->everyMinute()
    ->withoutOverlapping();

// Finish deploys made by Hostinger's Git integration, which only pulls files:
// when the code on disk changes, run migrations and rebuild caches in-process.
Schedule::call(function () {
    Artisan::call('deploy:post-pull');
})->name('deploy:post-pull')
    ->everyMinute()
    ->withoutOverlapping();

// Apply deferred YouTube custom thumbnails once processing has finished
// (thumbnails.set before that is silently ignored on Shorts).
Schedule::call(function () {
    Artisan::call('posts:apply-youtube-thumbnails');
})->name('posts:apply-youtube-thumbnails')
    ->everyMinute()
    ->withoutOverlapping();
