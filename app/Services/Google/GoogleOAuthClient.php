<?php

namespace App\Services\Google;

use App\Models\SocialAccount;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GoogleOAuthClient
{
    protected ?string $clientId;

    protected ?string $clientSecret;

    protected string $redirectUri;

    public function __construct()
    {
        $this->clientId = config('google.client_id');
        $this->clientSecret = config('google.client_secret');
        $this->redirectUri = config('google.redirect_uri');
    }

    protected function requireClientId(): string
    {
        if (empty($this->clientId)) {
            throw new \RuntimeException('GOOGLE_CLIENT_ID is not configured. Set it in your .env file.');
        }

        return $this->clientId;
    }

    protected function requireClientSecret(): string
    {
        if (empty($this->clientSecret)) {
            throw new \RuntimeException('GOOGLE_CLIENT_SECRET is not configured. Set it in your .env file.');
        }

        return $this->clientSecret;
    }

    protected function client(): PendingRequest
    {
        return Http::timeout(30)
            ->connectTimeout(10)
            ->retry(
                times: 1,
                sleepMilliseconds: 100,
                when: function (?\Throwable $exception): bool {
                    if ($exception === null) {
                        return false;
                    }

                    if ($exception instanceof ConnectionException) {
                        return true;
                    }

                    if ($exception instanceof RequestException) {
                        return $exception->response->serverError();
                    }

                    return false;
                },
                throw: false,
            );
    }

    public function getOAuthUrl(?string $state = null): string
    {
        $params = http_build_query([
            'client_id' => $this->requireClientId(),
            'redirect_uri' => $this->redirectUri,
            'response_type' => 'code',
            'scope' => implode(' ', config('google.scopes', [])),
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'state' => $state ?? csrf_token(),
        ]);

        return config('google.oauth_url').'?'.$params;
    }

    public function exchangeCodeForToken(string $code): array
    {
        $response = $this->client()->asForm()->post(config('google.token_url'), [
            'code' => $code,
            'client_id' => $this->requireClientId(),
            'client_secret' => $this->requireClientSecret(),
            'redirect_uri' => $this->redirectUri,
            'grant_type' => 'authorization_code',
        ]);

        return $this->handleTokenResponse($response, 'exchangeCodeForToken');
    }

    public function refreshAccessToken(string $refreshToken): array
    {
        $response = $this->client()->asForm()->post(config('google.token_url'), [
            'client_id' => $this->requireClientId(),
            'client_secret' => $this->requireClientSecret(),
            'refresh_token' => $refreshToken,
            'grant_type' => 'refresh_token',
        ]);

        return $this->handleTokenResponse($response, 'refreshAccessToken');
    }

    /**
     * Ensure the account has a valid access token, refreshing if needed.
     *
     * @throws GoogleApiException
     */
    public function ensureValidAccessToken(SocialAccount $account): string
    {
        $buffer = (int) config('google.token_refresh_buffer_seconds', 300);

        if ($account->token_expires_at && $account->token_expires_at->subSeconds($buffer)->isFuture()) {
            return $account->access_token;
        }

        if (! $account->refresh_token) {
            throw new GoogleApiException(
                'No refresh token available. Please reconnect your YouTube channel.',
                401,
                'invalid_grant'
            );
        }

        $tokenData = $this->refreshAccessToken($account->refresh_token);

        $expiresIn = (int) ($tokenData['expires_in'] ?? 3600);

        $account->update([
            'access_token' => $tokenData['access_token'],
            'token_expires_at' => now()->addSeconds($expiresIn),
            'last_error' => null,
        ]);

        return $tokenData['access_token'];
    }

    public function getYouTubeChannels(string $accessToken): array
    {
        $response = $this->client()
            ->withToken($accessToken)
            ->get(config('google.api_url').'/channels', [
                'part' => 'snippet,contentDetails,statistics',
                'mine' => 'true',
            ]);

        return $this->handleApiResponse($response, 'getYouTubeChannels');
    }

    protected function handleTokenResponse(Response $response, string $method): array
    {
        $data = $response->json();
        $data = is_array($data) ? $data : [];

        if ($response->failed() || isset($data['error'])) {
            $error = $data['error'] ?? 'unknown_error';
            $description = $data['error_description'] ?? (is_string($error) ? $error : 'Unknown error');
            $reason = is_string($error) ? $error : ($error['reason'] ?? null);

            Log::error("Google OAuth Error [{$method}]", [
                'error' => $error,
                'description' => $description,
                'status' => $response->status(),
            ]);

            throw new GoogleApiException(
                (string) $description,
                $response->status(),
                is_string($reason) ? $reason : null
            );
        }

        return $data;
    }

    protected function handleApiResponse(Response $response, string $method): array
    {
        $data = $response->json();
        $data = is_array($data) ? $data : [];

        if ($response->failed() || isset($data['error'])) {
            $error = is_array($data['error'] ?? null) ? $data['error'] : ['message' => 'Unknown error'];
            $reason = null;
            $status = $error['status'] ?? null;

            if (isset($error['errors'][0]['reason'])) {
                $reason = $error['errors'][0]['reason'];
            }

            Log::error("Google API Error [{$method}]", [
                'error' => $error,
                'status' => $response->status(),
            ]);

            throw new GoogleApiException(
                (string) ($error['message'] ?? 'Unknown error'),
                $response->status(),
                $reason,
                is_string($status) ? $status : null
            );
        }

        return $data;
    }
}
