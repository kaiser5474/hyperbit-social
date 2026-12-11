<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Google/YouTube API Configuration
    |--------------------------------------------------------------------------
    |
    | Configure your Google Cloud OAuth credentials here.
    | Create a project at https://console.cloud.google.com
    | Enable YouTube Data API v3 and create OAuth 2.0 credentials.
    |
    */

    'client_id' => env('GOOGLE_CLIENT_ID'),
    'client_secret' => env('GOOGLE_CLIENT_SECRET'),
    'redirect_uri' => env('GOOGLE_REDIRECT_URI', config('app.url').'/auth/google/callback'),

    /*
    |--------------------------------------------------------------------------
    | OAuth Scopes
    |--------------------------------------------------------------------------
    |
    | Scopes required for YouTube video uploads.
    | - youtube.upload: Upload videos
    | - youtube.readonly: Read channel info
    |
    */

    'scopes' => [
        'https://www.googleapis.com/auth/youtube.upload',
        'https://www.googleapis.com/auth/youtube.readonly',
    ],

    /*
    |--------------------------------------------------------------------------
    | API Endpoints
    |--------------------------------------------------------------------------
    */

    'oauth_url' => 'https://accounts.google.com/o/oauth2/v2/auth',
    'token_url' => 'https://oauth2.googleapis.com/token',
    'api_url' => 'https://www.googleapis.com/youtube/v3',
    'upload_url' => 'https://www.googleapis.com/upload/youtube/v3/videos',
    // thumbnails.set is covered by youtube.upload — no extra OAuth scope required.
    'upload_url_thumbnails' => 'https://www.googleapis.com/upload/youtube/v3/thumbnails/set',

    /*
    |--------------------------------------------------------------------------
    | Token Settings
    |--------------------------------------------------------------------------
    */

    'token_refresh_buffer_seconds' => 300,
];
