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

    /**
     * Add Meta's AI disclosure to a published Page feed post.
     *
     * /feed and /photos do not accept the flag when creating the post, so it is
     * set by editing the post (Graph API v27.0+).
     */
    public function labelFacebookPostAsAiGenerated(string $postId, string $accessToken): array
    {
        $response = $this->client()->post("/{$this->aiLabelVersion()}/{$postId}", [
            'access_token' => $accessToken,
            'is_ai_generated' => true,
        ]);

        return $this->handleResponse($response, 'labelFacebookPostAsAiGenerated');
    }

    /**
     * Editing is_ai_generated needs v27.0 or later, while the app may be configured for an older version.
     */
    protected function aiLabelVersion(): string
    {
        return version_compare(ltrim($this->version, 'v'), '27.0', '>=') ? $this->version : 'v27.0';
    }

    /**
     * Post a comment on a Facebook Page feed story / video.
     * Requires pages_manage_engagement on the Page access token.
     * Use the feed story id (post_id), not a photo object id.
     */
    public function commentOnFacebookPost(string $postId, string $accessToken, string $message): array
    {
        $response = $this->client()->post("/{$this->version}/{$postId}/comments", [
            'access_token' => $accessToken,
            'message' => $message,
        ]);

        return $this->handleResponse($response, 'commentOnFacebookPost');
    }

    /**
     * List comments on a Facebook Page feed story / video.
     * Requires pages_read_user_content (and typically pages_read_engagement).
     *
     * @param  array{limit?: int, after?: string, before?: string, include_replies?: bool}  $options
     */
    public function getFacebookPostComments(string $postId, string $accessToken, array $options = []): array
    {
        $includeReplies = $options['include_replies'] ?? true;
        $fields = 'id,message,from{id,name},created_time,like_count,comment_count';

        if ($includeReplies) {
            $fields .= ',comments.summary(true).limit(25){id,message,from{id,name},created_time,like_count}';
        }

        $params = [
            'access_token' => $accessToken,
            'fields' => $fields,
            'limit' => max(1, min(100, (int) ($options['limit'] ?? 25))),
            'order' => 'chronological',
        ];

        if (! empty($options['after'])) {
            $params['after'] = $options['after'];
        }

        if (! empty($options['before'])) {
            $params['before'] = $options['before'];
        }

        $response = $this->client()->get("/{$this->version}/{$postId}/comments", $params);

        return $this->handleResponse($response, 'getFacebookPostComments');
    }

    /**
     * Reply to a Facebook comment (POST /{comment-id}/comments).
     * Requires pages_manage_engagement.
     */
    public function replyToFacebookComment(string $commentId, string $accessToken, string $message): array
    {
        $response = $this->client()->post("/{$this->version}/{$commentId}/comments", [
            'access_token' => $accessToken,
            'message' => $message,
        ]);

        return $this->handleResponse($response, 'replyToFacebookComment');
    }

    /**
     * List comments on an Instagram Business media object.
     * Requires instagram_manage_comments (and typically instagram_basic).
     *
     * @param  array{limit?: int, after?: string, before?: string, include_replies?: bool}  $options
     */
    public function getInstagramMediaComments(string $mediaId, string $accessToken, array $options = []): array
    {
        $includeReplies = $options['include_replies'] ?? true;
        $fields = 'id,text,username,timestamp,like_count';

        if ($includeReplies) {
            $fields .= ',replies{id,text,username,timestamp,like_count}';
        }

        $params = [
            'access_token' => $accessToken,
            'fields' => $fields,
            'limit' => max(1, min(100, (int) ($options['limit'] ?? 25))),
        ];

        if (! empty($options['after'])) {
            $params['after'] = $options['after'];
        }

        if (! empty($options['before'])) {
            $params['before'] = $options['before'];
        }

        $response = $this->client()->get("/{$this->version}/{$mediaId}/comments", $params);

        return $this->handleResponse($response, 'getInstagramMediaComments');
    }

    /**
     * Post a comment on Instagram Business media.
     * Requires instagram_manage_comments.
     */
    public function commentOnInstagramMedia(string $mediaId, string $accessToken, string $message): array
    {
        $response = $this->client()->post("/{$this->version}/{$mediaId}/comments", [
            'access_token' => $accessToken,
            'message' => $message,
        ]);

        return $this->handleResponse($response, 'commentOnInstagramMedia');
    }

    /**
     * Reply to an Instagram comment (POST /{comment-id}/replies).
     * Requires instagram_manage_comments.
     */
    public function replyToInstagramComment(string $commentId, string $accessToken, string $message): array
    {
        $response = $this->client()->post("/{$this->version}/{$commentId}/replies", [
            'access_token' => $accessToken,
            'message' => $message,
        ]);

        return $this->handleResponse($response, 'replyToInstagramComment');
    }

    public function createInstagramMediaContainer(
        string $instagramAccountId,
        string $accessToken,
        string $imageUrl,
        ?string $caption = null,
        bool $isAiGenerated = false
    ): array {
        $params = [
            'access_token' => $accessToken,
            'image_url' => $imageUrl,
        ];

        if ($caption) {
            $params['caption'] = $caption;
        }

        if ($isAiGenerated) {
            $params['is_ai_generated'] = true;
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
        bool $shareToFeed = true,
        bool $isAiGenerated = false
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

        if ($isAiGenerated) {
            $params['is_ai_generated'] = true;
        }

        $response = $this->client()->post("/{$this->version}/{$instagramAccountId}/media", $params);

        return $this->handleResponse($response, 'createInstagramReelsContainer');
    }

    /**
     * Max Facebook Reel binary upload size (shared hosting / Meta practical limit).
     */
    public const FACEBOOK_REEL_MAX_BYTES = 100 * 1024 * 1024;

    /**
     * Publish a Facebook Page Reel via the official video_reels upload flow.
     *
     * Primary path: stream local binary bytes to rupload.facebook.com (avoids
     * Hostinger rate-limiting Meta's file_url fetcher). file_url is only used
     * when no local file is available, or as a single fallback after binary fails.
     *
     * @return array{video_id: string, success?: bool, ...}
     */
    public function publishFacebookReel(
        string $pageId,
        string $accessToken,
        string $description,
        ?string $publicVideoUrl = null,
        ?string $localVideoPath = null,
        bool $isAiGenerated = false
    ): array {
        $hasLocal = is_string($localVideoPath) && $localVideoPath !== '' && is_readable($localVideoPath);
        $hasUrl = is_string($publicVideoUrl) && $publicVideoUrl !== '';

        if (! $hasLocal && ! $hasUrl) {
            throw new MetaApiException(
                'A public video URL or a readable local video file is required to upload a Facebook Reel.',
                400
            );
        }

        $primaryIsBinary = $hasLocal;
        $session = $this->startFacebookReelUpload($pageId, $accessToken);
        [$videoId, $uploadUrl] = $this->extractFacebookReelSession($session);

        try {
            if ($primaryIsBinary) {
                $this->uploadFacebookReelBinary($uploadUrl, $accessToken, $localVideoPath);
            } else {
                $this->uploadFacebookReelFromUrl($uploadUrl, $accessToken, $publicVideoUrl);
            }
        } catch (MetaApiException $primaryError) {
            $canFallback = $primaryIsBinary ? $hasUrl : $hasLocal;

            if (! $canFallback) {
                throw $primaryError;
            }

            Log::warning('Facebook Reel primary upload failed; trying fallback method', [
                'primary' => $primaryIsBinary ? 'binary' : 'file_url',
                'fallback' => $primaryIsBinary ? 'file_url' : 'binary',
                'error' => $primaryError->getMessage(),
                'code' => $primaryError->getCode(),
                'type' => $primaryError->getErrorType(),
            ]);

            // Start a fresh upload session for the alternate method.
            $session = $this->startFacebookReelUpload($pageId, $accessToken);
            [$videoId, $uploadUrl] = $this->extractFacebookReelSession($session);

            if ($primaryIsBinary) {
                $this->uploadFacebookReelFromUrl($uploadUrl, $accessToken, $publicVideoUrl);
            } else {
                $this->uploadFacebookReelBinary($uploadUrl, $accessToken, $localVideoPath);
            }
        }

        $finish = $this->finishFacebookReelUpload(
            $pageId,
            $accessToken,
            $videoId,
            $description,
            $isAiGenerated
        );

        return array_merge($finish, ['video_id' => $videoId]);
    }

    /**
     * @return array{0: string, 1: string} [video_id, upload_url]
     */
    protected function extractFacebookReelSession(array $session): array
    {
        $videoId = $session['video_id'] ?? null;
        $uploadUrl = $session['upload_url'] ?? null;

        if (! is_string($videoId) || $videoId === '' || ! is_string($uploadUrl) || $uploadUrl === '') {
            throw new MetaApiException(
                'Facebook did not return a video_id/upload_url for the Reel upload session.',
                500
            );
        }

        return [$videoId, $uploadUrl];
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

    /**
     * Upload a Reel video: prefer local binary streaming; fall back to file_url.
     *
     * @deprecated Prefer publishFacebookReel() which owns primary/fallback selection.
     */
    public function uploadFacebookReelVideo(
        string $uploadUrl,
        string $accessToken,
        ?string $publicVideoUrl = null,
        ?string $localVideoPath = null
    ): array {
        $hasLocal = is_string($localVideoPath) && $localVideoPath !== '' && is_readable($localVideoPath);
        $hasUrl = is_string($publicVideoUrl) && $publicVideoUrl !== '';

        if ($hasLocal) {
            return $this->uploadFacebookReelBinary($uploadUrl, $accessToken, $localVideoPath);
        }

        if ($hasUrl) {
            return $this->uploadFacebookReelFromUrl($uploadUrl, $accessToken, $publicVideoUrl);
        }

        throw new MetaApiException(
            'A public video URL or a readable local video file is required to upload a Facebook Reel.',
            400
        );
    }

    /**
     * Stream raw video bytes to rupload (primary path for Hostinger).
     */
    public function uploadFacebookReelBinary(
        string $uploadUrl,
        string $accessToken,
        string $localVideoPath
    ): array {
        if (! is_readable($localVideoPath)) {
            throw new MetaApiException('Video file is empty or unreadable.', 400);
        }

        $fileSize = filesize($localVideoPath);
        if ($fileSize === false || $fileSize === 0) {
            throw new MetaApiException('Video file is empty or unreadable.', 400);
        }

        if ($fileSize > self::FACEBOOK_REEL_MAX_BYTES) {
            throw new MetaApiException('Video file exceeds the 100 MB upload limit.', 400);
        }

        $stream = fopen($localVideoPath, 'rb');
        if ($stream === false) {
            throw new MetaApiException('Could not read video file for upload.', 400);
        }

        // Do not fclose() here: Guzzle wraps the resource and Http::fake may
        // re-read the body later. Closing early causes "not a valid stream".
        $response = $this->ruploadClient()
            ->withHeaders([
                'Authorization' => 'OAuth '.$accessToken,
                'offset' => '0',
                'file_size' => (string) $fileSize,
                'Content-Type' => 'application/octet-stream',
            ])
            ->withBody($stream, 'application/octet-stream')
            ->post($uploadUrl);

        return $this->handleResponse($response, 'uploadFacebookReelVideo');
    }

    /**
     * Ask Meta to fetch the video from a public HTTPS URL (fallback / URL-only posts).
     *
     * Sends an empty body — Http::post($url) alone would JSON-encode [] and break rupload.
     */
    public function uploadFacebookReelFromUrl(
        string $uploadUrl,
        string $accessToken,
        string $publicVideoUrl
    ): array {
        $response = $this->ruploadClient()
            ->withHeaders([
                'Authorization' => 'OAuth '.$accessToken,
                'file_url' => $publicVideoUrl,
            ])
            ->withBody('', 'application/octet-stream')
            ->post($uploadUrl);

        return $this->handleResponse($response, 'uploadFacebookReelVideo');
    }

    public function finishFacebookReelUpload(
        string $pageId,
        string $accessToken,
        string $videoId,
        ?string $description = null,
        bool $isAiGenerated = false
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

        $version = $this->version;

        if ($isAiGenerated) {
            $params['is_ai_generated'] = true;
            $version = $this->aiLabelVersion();
        }

        $response = $this->client()->post("/{$version}/{$pageId}/video_reels", $params);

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
        // Shared hosting max_execution_time is often 360s; leave headroom for start/finish.
        return Http::timeout(300)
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

        $debugInfo = is_array($data['debug_info'] ?? null) ? $data['debug_info'] : null;
        $hasGraphError = isset($data['error']);
        $hasDebugError = $debugInfo !== null;

        if ($response->failed() || $hasGraphError || $hasDebugError) {
            $error = is_array($data['error'] ?? null)
                ? $data['error']
                : [];

            $debugType = is_string($debugInfo['type'] ?? null) ? $debugInfo['type'] : null;
            $debugMessage = is_string($debugInfo['message'] ?? null) ? $debugInfo['message'] : null;

            $message = is_string($error['message'] ?? null) && $error['message'] !== ''
                ? $error['message']
                : ($debugMessage ?: 'Unknown error');

            if ($debugType && $debugMessage && $message !== $debugMessage) {
                $message = "{$message} [{$debugType}: {$debugMessage}]";
            } elseif ($debugType && $message === $debugMessage) {
                $message = "{$debugType}: {$debugMessage}";
            } elseif ($debugType && ! $debugMessage) {
                $message = "{$message} [{$debugType}]";
            }

            $errorType = is_string($error['type'] ?? null) && $error['type'] !== ''
                ? $error['type']
                : $debugType;

            $code = isset($error['code'])
                ? (int) $error['code']
                : (int) $response->status();

            Log::error("Meta API Error [{$method}]", [
                'error' => $error !== [] ? $error : null,
                'debug_info' => $debugInfo,
                'status' => $response->status(),
                'message' => $message,
            ]);

            throw new MetaApiException(
                $message,
                $code,
                isset($error['error_subcode']) ? (int) $error['error_subcode'] : null,
                $errorType
            );
        }

        return $data;
    }
}
