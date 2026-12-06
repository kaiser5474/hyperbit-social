<?php

namespace App\Services\Publishers;

use App\Contracts\PublisherInterface;
use App\Contracts\PublishResult;
use App\Models\PostChannel;
use App\Models\SocialAccount;
use App\Services\Google\GoogleApiException;
use App\Services\Google\GoogleOAuthClient;
use App\Services\Google\YouTubeClient;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class YouTubePublisher implements PublisherInterface
{
    public function __construct(
        protected GoogleOAuthClient $oauth,
        protected YouTubeClient $youtube
    ) {}

    public function supports(SocialAccount $account): bool
    {
        return $account->platform === SocialAccount::PLATFORM_YOUTUBE;
    }

    public function publish(PostChannel $postChannel): PublishResult
    {
        $post = $postChannel->post;
        $account = $postChannel->socialAccount;

        if (! $post->hasVideo()) {
            return PublishResult::failure(
                __('YouTube posts require a video. Text or image-only posts cannot be published to YouTube.'),
                'VIDEO_REQUIRED'
            );
        }

        try {
            $postChannel->markAsPublishing();

            $accessToken = $this->oauth->ensureValidAccessToken($account);

            $filePath = $this->resolveLocalVideoPath($post->video_path);

            if ($filePath === null) {
                return PublishResult::failure(
                    __('Video file not found on disk. Please re-upload the video.'),
                    'VIDEO_MISSING'
                );
            }

            $mimeType = $post->video_type ?: 'video/mp4';

            $metadata = [
                'title' => $post->getYouTubeTitle(),
                'description' => $post->content,
                'privacyStatus' => $post->youtube_privacy ?: 'public',
                'tags' => $post->youtube_tags ?? [],
            ];

            $result = $this->youtube->uploadVideo($accessToken, $filePath, $metadata, $mimeType);

            $videoId = $result['id'] ?? null;

            if (! is_string($videoId) || $videoId === '') {
                return PublishResult::failure('No video ID returned from YouTube');
            }

            $permalink = $this->youtube->getVideoPermalink($videoId);

            $account->markAsUsed();

            Log::info('Published to YouTube', [
                'post_id' => $post->id,
                'channel_id' => $account->platform_id,
                'platform_post_id' => $videoId,
                'permalink' => $permalink,
            ]);

            return PublishResult::success($videoId, $permalink);

        } catch (GoogleApiException $e) {
            Log::error('YouTube publish failed', [
                'post_id' => $post->id,
                'channel_id' => $account->platform_id,
                'error' => $e->getMessage(),
                'code' => $e->getCode(),
                'reason' => $e->getErrorReason(),
            ]);

            $account->markError($e->getUserFriendlyMessage());

            return PublishResult::failure(
                $e->getUserFriendlyMessage(),
                $e->getErrorReason() ?? (string) $e->getCode()
            );

        } catch (\Exception $e) {
            Log::error('YouTube publish unexpected error', [
                'post_id' => $post->id,
                'error' => $e->getMessage(),
            ]);

            return PublishResult::failure($e->getMessage());
        }
    }

    public function getPlatformName(): string
    {
        return 'YouTube';
    }

    protected function resolveLocalVideoPath(?string $videoPath): ?string
    {
        if (! $videoPath) {
            return null;
        }

        $fullPath = Storage::disk('public')->path($videoPath);

        if (is_readable($fullPath)) {
            return $fullPath;
        }

        // Fallback for environments without storage:link / public disk path quirks
        $alt = storage_path('app/public/'.$videoPath);

        return is_readable($alt) ? $alt : null;
    }
}
