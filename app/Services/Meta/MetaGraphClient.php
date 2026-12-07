<?php

namespace App\Services\Meta;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MetaGraphClient
{
    protected string $baseUrl;

    protected string $version;

    protected string $appId;

    protected ?string $appSecret;

    public function __construct()
    {
        $this->version = config('meta.graph_version', 'v22.0');
        $this->baseUrl = config('meta.graph_url', 'https://graph.facebook.com');
        $this->appId = config('meta.app_id') ?? '';
        $this->appSecret = config('meta.app_secret');
    }

    protected function requireAppSecret(): string
    {
        if (empty($this->appSecret)) {
            throw new \RuntimeException('META_APP_SECRET is not configured. Set it in your .env file.');
        }

        return $this->appSecret;
    }

    protected function client(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            ->timeout(15)
            ->connectTimeout(5)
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

    public function getOAuthUrl(string $redirectUri, array $scopes = [], ?string $state = null): string
    {
        $loginConfigId = config('meta.login_config_id');
        $state ??= csrf_token();

        if ($loginConfigId) {
            $params = http_build_query([
                'client_id' => $this->appId,
                'redirect_uri' => $redirectUri,
                'config_id' => $loginConfigId,
                'response_type' => 'code',
                'override_default_response_type' => 'true',
                'state' => $state,
            ]);
        } else {
            $scopes = $scopes ?: config('meta.scopes', []);
            $params = http_build_query([
                'client_id' => $this->appId,
                'redirect_uri' => $redirectUri,
                'scope' => implode(',', $scopes),
                'response_type' => 'code',
                'state' => $state,
            ]);
        }

        return config('meta.oauth_url')."/{$this->version}/dialog/oauth?{$params}";
    }

    public function exchangeCodeForToken(string $code, string $redirectUri): array
    {
        $response = $this->client()->get("/{$this->version}/oauth/access_token", [
            'client_id' => $this->appId,
            'client_secret' => $this->requireAppSecret(),
            'redirect_uri' => $redirectUri,
            'code' => $code,
        ]);

        return $this->handleResponse($response, 'exchangeCodeForToken');
    }

    public function getLongLivedToken(string $shortLivedToken): array
    {
        $response = $this->client()->get("/{$this->version}/oauth/access_token", [
            'grant_type' => 'fb_exchange_token',
            'client_id' => $this->appId,
            'client_secret' => $this->requireAppSecret(),
            'fb_exchange_token' => $shortLivedToken,
        ]);

        return $this->handleResponse($response, 'getLongLivedToken');
    }

    public function getMe(string $accessToken, array $fields = ['id', 'name', 'picture']): array
    {
        $response = $this->client()->get("/{$this->version}/me", [
            'access_token' => $accessToken,
            'fields' => implode(',', $fields),
        ]);

        return $this->handleResponse($response, 'getMe');
    }

    public function getPages(string $userAccessToken): array
    {
        $response = $this->client()->get("/{$this->version}/me/accounts", [
            'access_token' => $userAccessToken,
            'fields' => 'id,name,access_token,category,picture,instagram_business_account',
        ]);

        return $this->handleResponse($response, 'getPages');
    }

    public function getPageLongLivedToken(string $pageId, string $userAccessToken): array
    {
        $response = $this->client()->get("/{$this->version}/{$pageId}", [
            'access_token' => $userAccessToken,
            'fields' => 'access_token',
        ]);

        return $this->handleResponse($response, 'getPageLongLivedToken');
    }

    public function getInstagramAccount(string $instagramBusinessAccountId, string $accessToken): array
    {
        $response = $this->client()->get("/{$this->version}/{$instagramBusinessAccountId}", [
            'access_token' => $accessToken,
            'fields' => 'id,username,name,profile_picture_url,followers_count,media_count',
        ]);

        return $this->handleResponse($response, 'getInstagramAccount');
    }

    public function publishToFacebookFeed(string $pageId, string $accessToken, string $message, ?string $link = null): array
    {
        $params = [
            'access_token' => $accessToken,
            'message' => $message,
            'published' => true,
        ];

        if ($link) {
            $params['link'] = $link;
        }

        $response = $this->client()->post("/{$this->version}/{$pageId}/feed", $params);

        return $this->handleResponse($response, 'publishToFacebookFeed');
    }

    public function publishPhotoToFacebook(string $pageId, string $accessToken, string $imageUrl, ?string $caption = null): array
    {
        $params = [
            'access_token' => $accessToken,
            'url' => $imageUrl,
            // Explicit: Graph /photos can create an unpublished photo object with only `id`
            // (not visible on the Page feed or Photos tab) unless published=true.
            'published' => true,
            'no_story' => false,
        ];

        if ($caption) {
            $params['caption'] = $caption;
        }

        $response = $this->client()->post("/{$this->version}/{$pageId}/photos", $params);

        return $this->handleResponse($response, 'publishPhotoToFacebook');
    }

    public function publishPhotoStoryToFacebookFeed(
        string $pageId,
        string $accessToken,
        string $photoId,
        ?string $message = null
    ): array {
        $params = [
            'access_token' => $accessToken,
            'published' => true,
            'attached_media' => [
                ['media_fbid' => $photoId],
            ],
        ];

        if ($message) {
            $params['message'] = $message;
        }

        $response = $this->client()->post("/{$this->version}/{$pageId}/feed", $params);

        return $this->handleResponse($response, 'publishPhotoStoryToFacebookFeed');
    }

    public function createInstagramMediaContainer(
        string $instagramAccountId,
        string $accessToken,
        string $imageUrl,
        ?string $caption = null
    ): array {
        $params = [
            'access_token' => $accessToken,
            'image_url' => $imageUrl,
        ];

        if ($caption) {
            $params['caption'] = $caption;
        }

        $response = $this->client()->post("/{$this->version}/{$instagramAccountId}/media", $params);

        return $this->handleResponse($response, 'createInstagramMediaContainer');
    }

    /**
     * Create an Instagram Reels media container.
     *
     * Instagram requires a publicly reachable HTTPS video_url (e.g. /storage/...).
     */
    public function createInstagramReelsContainer(
        string $instagramAccountId,
        string $accessToken,
        string $videoUrl,
        ?string $caption = null,
        bool $shareToFeed = true
    ): array {
        $params = [
            'access_token' => $accessToken,
            'media_type' => 'REELS',
            'video_url' => $videoUrl,
            'share_to_feed' => $shareToFeed ? 'true' : 'false',
        ];

        if ($caption) {
            $params['caption'] = $caption;
        }

        $response = $this->client()->post("/{$this->version}/{$instagramAccountId}/media", $params);

        return $this->handleResponse($response, 'createInstagramReelsContainer');
    }

    /**
     * Publish a Facebook Page Reel via the official video_reels upload flow.
     *
     * Prefer a public HTTPS file URL when available (Meta fetches it). Otherwise
     * upload the local binary to rupload.facebook.com.
     *
     * @return array{video_id: string, success?: bool, ...}
     */
    public function publishFacebookReel(
        string $pageId,
        string $accessToken,
        string $description,
        ?string $publicVideoUrl = null,
        ?string $localVideoPath = null
    ): array {
        $session = $this->startFacebookReelUpload($pageId, $accessToken);
        $videoId = $session['video_id'] ?? null;
        $uploadUrl = $session['upload_url'] ?? null;

        if (! is_string($videoId) || $videoId === '' || ! is_string($uploadUrl) || $uploadUrl === '') {
            throw new MetaApiException(
                'Facebook did not return a video_id/upload_url for the Reel upload session.',
                500
            );
        }

        $this->uploadFacebookReelVideo(
            $uploadUrl,
            $accessToken,
            $publicVideoUrl,
            $localVideoPath
        );

        $finish = $this->finishFacebookReelUpload(
            $pageId,
            $accessToken,
            $videoId,
            $description
        );

        return array_merge($finish, ['video_id' => $videoId]);
    }

    /**
     * @return array{video_id: string, upload_url: string, ...}
     */
    public function startFacebookReelUpload(string $pageId, string $accessToken): array
    {
        $response = $this->client()->post("/{$this->version}/{$pageId}/video_reels", [
            'access_token' => $accessToken,
            'upload_phase' => 'start',
        ]);

        return $this->handleResponse($response, 'startFacebookReelUpload');
    }

    public function uploadFacebookReelVideo(
        string $uploadUrl,
        string $accessToken,
        ?string $publicVideoUrl = null,
        ?string $localVideoPath = null
    ): array {
        $headers = [
            'Authorization' => 'OAuth '.$accessToken,
        ];

        $request = $this->ruploadClient()->withHeaders($headers);

        if (is_string($publicVideoUrl) && $publicVideoUrl !== '') {
            $response = $request->withHeaders([
                'file_url' => $publicVideoUrl,
            ])->post($uploadUrl);
        } elseif (is_string($localVideoPath) && $localVideoPath !== '' && is_readable($localVideoPath)) {
            $fileSize = filesize($localVideoPath);
            if ($fileSize === false || $fileSize === 0) {
                throw new MetaApiException('Video file is empty or unreadable.', 400);
            }

            $binary = file_get_contents($localVideoPath);
            if ($binary === false) {
                throw new MetaApiException('Could not read video file for upload.', 400);
            }

            $response = $request->withHeaders([
                'offset' => '0',
                'file_size' => (string) $fileSize,
                'Content-Type' => 'application/octet-stream',
            ])->withBody($binary, 'application/octet-stream')->post($uploadUrl);
        } else {
            throw new MetaApiException(
                'A public video URL or a readable local video file is required to upload a Facebook Reel.',
                400
            );
        }

        return $this->handleResponse($response, 'uploadFacebookReelVideo');
    }

    public function finishFacebookReelUpload(
        string $pageId,
        string $accessToken,
        string $videoId,
        ?string $description = null
    ): array {
        $params = [
            'access_token' => $accessToken,
            'upload_phase' => 'finish',
            'video_id' => $videoId,
            'video_state' => 'PUBLISHED',
        ];

        if ($description !== null && $description !== '') {
            $params['description'] = $description;
        }

        $response = $this->client()->post("/{$this->version}/{$pageId}/video_reels", $params);

        return $this->handleResponse($response, 'finishFacebookReelUpload');
    }

    /**
     * Optional status poll after finish. Returns Meta's status payload.
     */
    public function getFacebookVideoStatus(string $videoId, string $accessToken): array
    {
        $response = $this->client()->get("/{$this->version}/{$videoId}", [
            'access_token' => $accessToken,
            'fields' => 'status',
        ]);

        return $this->handleResponse($response, 'getFacebookVideoStatus');
    }

    protected function ruploadClient(): PendingRequest
    {
        return Http::timeout(120)
            ->connectTimeout(15)
            ->retry(
                times: 1,
                sleepMilliseconds: 200,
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

    public function getInstagramContainerStatus(string $containerId, string $accessToken): array
    {
        $response = $this->client()->get("/{$this->version}/{$containerId}", [
            'access_token' => $accessToken,
            'fields' => 'status_code,status',
        ]);

        return $this->handleResponse($response, 'getInstagramContainerStatus');
    }

    public function publishInstagramMedia(string $instagramAccountId, string $accessToken, string $containerId): array
    {
        $response = $this->client()->post("/{$this->version}/{$instagramAccountId}/media_publish", [
            'access_token' => $accessToken,
            'creation_id' => $containerId,
        ]);

        return $this->handleResponse($response, 'publishInstagramMedia');
    }

    public function getPostPermalink(string $postId, string $accessToken): ?string
    {
        try {
            $response = $this->client()->get("/{$this->version}/{$postId}", [
                'access_token' => $accessToken,
                'fields' => 'permalink_url',
            ]);

            $data = $this->handleResponse($response, 'getPostPermalink');

            return $data['permalink_url'] ?? null;
        } catch (\Exception $e) {
            Log::warning('Failed to get permalink', ['post_id' => $postId, 'error' => $e->getMessage()]);

            return null;
        }
    }

    public function getInstagramMediaPermalink(string $mediaId, string $accessToken): ?string
    {
        try {
            $response = $this->client()->get("/{$this->version}/{$mediaId}", [
                'access_token' => $accessToken,
                'fields' => 'permalink',
            ]);

            $data = $this->handleResponse($response, 'getInstagramMediaPermalink');

            return $data['permalink'] ?? null;
        } catch (\Exception $e) {
            Log::warning('Failed to get Instagram permalink', [
                'media_id' => $mediaId,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    public function getFacebookPostInsights(string $postId, string $accessToken, array $metrics = []): array
    {
        $metrics = $metrics ?: [
            'post_media_view',
            'post_total_media_view_unique',
        ];

        $response = $this->client()->get("/{$this->version}/{$postId}/insights", [
            'access_token' => $accessToken,
            'metric' => implode(',', $metrics),
            'period' => 'lifetime',
        ]);

        return $this->handleResponse($response, 'getFacebookPostInsights');
    }

    public function getFacebookPostEngagement(string $postId, string $accessToken): array
    {
        $response = $this->client()->get("/{$this->version}/{$postId}", [
            'access_token' => $accessToken,
            'fields' => 'reactions.summary(true),comments.summary(true),shares',
        ]);

        return $this->handleResponse($response, 'getFacebookPostEngagement');
    }

    public function getInstagramMediaInsights(string $mediaId, string $accessToken, array $metrics = []): array
    {
        $metrics = $metrics ?: [
            'reach',
            'views',
            'likes',
            'comments',
        ];

        $response = $this->client()->get("/{$this->version}/{$mediaId}/insights", [
            'access_token' => $accessToken,
            'metric' => implode(',', $metrics),
        ]);

        return $this->handleResponse($response, 'getInstagramMediaInsights');
    }

    public function getInstagramMediaEngagement(string $mediaId, string $accessToken): array
    {
        $response = $this->client()->get("/{$this->version}/{$mediaId}", [
            'access_token' => $accessToken,
            'fields' => 'like_count,comments_count',
        ]);

        return $this->handleResponse($response, 'getInstagramMediaEngagement');
    }

    public function debugToken(string $accessToken): array
    {
        $response = $this->client()->get("/{$this->version}/debug_token", [
            'input_token' => $accessToken,
            'access_token' => $this->appId.'|'.$this->requireAppSecret(),
        ]);

        return $this->handleResponse($response, 'debugToken');
    }

    public function parseSignedRequest(string $signedRequest): ?array
    {
        $parts = explode('.', $signedRequest, 2);
        if (count($parts) !== 2) {
            return null;
        }

        [$encodedSig, $payload] = $parts;

        $sig = $this->base64UrlDecode($encodedSig);
        $data = json_decode($this->base64UrlDecode($payload), true);

        if (! $data) {
            return null;
        }

        $expectedSig = hash_hmac('sha256', $payload, $this->requireAppSecret(), true);

        if (! hash_equals($sig, $expectedSig)) {
            Log::warning('Invalid signed_request signature');

            return null;
        }

        return $data;
    }

    protected function base64UrlDecode(string $input): string
    {
        return base64_decode(strtr($input, '-_', '+/'));
    }

    protected function handleResponse(Response $response, string $method): array
    {
        $data = $response->json();
        $data = is_array($data) ? $data : [];

        if ($response->failed() || isset($data['error'])) {
            $error = is_array($data['error'] ?? null)
                ? $data['error']
                : ['message' => 'Unknown error', 'code' => $response->status()];

            Log::error("Meta API Error [{$method}]", [
                'error' => $error,
                'status' => $response->status(),
            ]);

            throw new MetaApiException(
                (string) ($error['message'] ?? 'Unknown error'),
                (int) ($error['code'] ?? $response->status()),
                isset($error['error_subcode']) ? (int) $error['error_subcode'] : null,
                isset($error['type']) ? (string) $error['type'] : null
            );
        }

        return $data;
    }
}
