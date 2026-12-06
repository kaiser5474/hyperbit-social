<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\SocialAccount;
use App\Services\AvatarService;
use App\Services\Google\GoogleApiException;
use App\Services\Google\GoogleOAuthClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class GoogleController extends Controller
{
    public const OAUTH_STATE_SESSION_KEY = 'google_oauth_state';

    public function __construct(
        protected GoogleOAuthClient $client,
        protected AvatarService $avatarService
    ) {}

    public function redirect(Request $request): RedirectResponse
    {
        if (! config('google.client_id') || ! config('google.client_secret')) {
            return redirect()->route('accounts.index')
                ->with('error', __('YouTube is not configured. Set GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET in your .env file.'));
        }

        $state = Str::random(40);
        $request->session()->put(self::OAUTH_STATE_SESSION_KEY, $state);

        return redirect()->away($this->client->getOAuthUrl($state));
    }

    public function callback(Request $request): RedirectResponse
    {
        if ($request->has('error')) {
            Log::warning('Google OAuth error', [
                'error' => $request->get('error'),
                'error_description' => $request->get('error_description'),
            ]);

            $request->session()->forget(self::OAUTH_STATE_SESSION_KEY);

            return redirect()->route('accounts.index')
                ->with('error', __('YouTube connection was cancelled or failed.'));
        }

        if (! $this->isValidOAuthState($request)) {
            Log::warning('Google OAuth invalid state');

            return redirect()->route('accounts.index')
                ->with('error', __('Invalid OAuth state. Please try connecting again.'));
        }

        $code = $request->get('code');

        if (! $code) {
            return redirect()->route('accounts.index')
                ->with('error', __('Invalid response from Google.'));
        }

        try {
            $tokenData = $this->client->exchangeCodeForToken($code);

            $accessToken = $tokenData['access_token'] ?? null;
            $refreshToken = $tokenData['refresh_token'] ?? null;
            $expiresIn = (int) ($tokenData['expires_in'] ?? 3600);

            if (! is_string($accessToken) || $accessToken === '') {
                return redirect()->route('accounts.index')
                    ->with('error', __('Google did not return an access token.'));
            }

            $channelsResponse = $this->client->getYouTubeChannels($accessToken);
            $channels = $channelsResponse['items'] ?? [];

            if (empty($channels) || ! is_array($channels)) {
                return redirect()->route('accounts.index')
                    ->with('error', __('No YouTube channel found for this Google account. Create a YouTube channel first.'));
            }

            $user = $request->user();
            $connected = 0;

            foreach ($channels as $channel) {
                if (! is_array($channel) || empty($channel['id'])) {
                    continue;
                }

                if ($this->connectYouTubeChannel($user, $channel, $accessToken, $refreshToken, $expiresIn)) {
                    $connected++;
                }
            }

            if ($connected === 0) {
                return redirect()->route('accounts.index')
                    ->with('error', __('Could not connect any YouTube channels. Please try again.'));
            }

            $message = trans_choice(
                ':count YouTube channel connected.|:count YouTube channels connected.',
                $connected,
                ['count' => $connected]
            );

            if (! $refreshToken) {
                $message .= ' '.__('Note: No refresh token was returned. If publishing fails later, disconnect and reconnect with consent.');
            }

            return redirect()->route('accounts.index')
                ->with('success', $message)
                ->with('info', __('Note: Videos uploaded from unverified Google API projects are forced to private until Google completes the API audit.'));

        } catch (GoogleApiException $e) {
            Log::error('Google OAuth API error', [
                'error' => $e->getMessage(),
                'code' => $e->getCode(),
            ]);

            return redirect()->route('accounts.index')
                ->with('error', $e->getUserFriendlyMessage());

        } catch (\Exception $e) {
            Log::error('Google OAuth unexpected error', [
                'error' => $e->getMessage(),
            ]);

            return redirect()->route('accounts.index')
                ->with('error', __('An unexpected error occurred. Please try again.'));
        }
    }

    protected function isValidOAuthState(Request $request): bool
    {
        $expected = $request->session()->pull(self::OAUTH_STATE_SESSION_KEY);
        $provided = $request->get('state');

        if (! is_string($expected) || $expected === '' || ! is_string($provided) || $provided === '') {
            return false;
        }

        return hash_equals($expected, $provided);
    }

    protected function connectYouTubeChannel(
        $user,
        array $channel,
        string $accessToken,
        ?string $refreshToken,
        int $expiresIn
    ): bool {
        $channelId = (string) $channel['id'];
        $snippet = $channel['snippet'] ?? [];

        $existing = $user->socialAccounts()
            ->where('platform', SocialAccount::PLATFORM_YOUTUBE)
            ->where('platform_id', $channelId)
            ->first();

        $avatarUrl = $snippet['thumbnails']['default']['url']
            ?? $snippet['thumbnails']['medium']['url']
            ?? null;

        $data = [
            'access_token' => $accessToken,
            'token_expires_at' => now()->addSeconds($expiresIn),
            'platform_name' => $snippet['title'] ?? ('YouTube '.$channelId),
            'platform_username' => $snippet['customUrl'] ?? null,
            'avatar_url' => $avatarUrl,
            'is_active' => true,
            'last_error' => null,
        ];

        // Only overwrite refresh token when Google returns a new one
        if (is_string($refreshToken) && $refreshToken !== '') {
            $data['refresh_token'] = $refreshToken;
        } elseif (! $existing || ! $existing->refresh_token) {
            Log::warning('YouTube connect without refresh token', [
                'channel_id' => $channelId,
                'user_id' => $user->id,
            ]);
        }

        if ($existing) {
            $existing->update($data);
            $account = $existing;
        } else {
            if (empty($data['refresh_token'])) {
                // First connect needs a refresh token for long-term publishing
                Log::error('Cannot create YouTube account without refresh token', [
                    'channel_id' => $channelId,
                ]);

                return false;
            }

            $account = $user->socialAccounts()->create(array_merge($data, [
                'platform' => SocialAccount::PLATFORM_YOUTUBE,
                'platform_id' => $channelId,
            ]));
        }

        if ($avatarUrl) {
            $localPath = $this->avatarService->downloadAndStore($avatarUrl, $account);
            if ($localPath) {
                $account->update(['local_avatar_path' => $localPath]);
            }
        }

        return true;
    }
}
