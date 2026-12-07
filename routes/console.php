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
