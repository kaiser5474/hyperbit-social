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
            $madeForKids = $post->resolveYouTubeMadeForKids($account);

            $metadata = [
                'title' => $post->getYouTubeTitle(),
                'description' => $post->content,
                'privacyStatus' => $post->youtube_privacy ?: 'public',
                'tags' => $post->youtube_tags ?? [],
                'selfDeclaredMadeForKids' => $madeForKids,
                'containsSyntheticMedia' => (bool) $post->is_ai_generated,
            ];

            $result = $this->youtube->uploadVideo($accessToken, $filePath, $metadata, $mimeType);

            $videoId = $result['id'] ?? null;

            if (! is_string($videoId) || $videoId === '') {
                return PublishResult::failure('No video ID returned from YouTube');
            }

            $permalink = $this->youtube->getVideoPermalink($videoId);
            $warning = $this->deferCustomThumbnail($postChannel, $post);

            $account->markAsUsed();

            Log::info('Published to YouTube', [
                'post_id' => $post->id,
                'channel_id' => $account->platform_id,
                'platform_post_id' => $videoId,
                'permalink' => $permalink,
                'made_for_kids' => $madeForKids,
                'thumbnail_warning' => $warning,
            ]);

            return PublishResult::success($videoId, $permalink, $warning);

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

    /**
     * Do NOT call thumbnails.set here. On Shorts, YouTube silently ignores
     * a custom thumbnail set before processing finishes (200 OK, frame
     * kept). Mark it pending instead; posts:apply-youtube-thumbnails
     * applies it once processingStatus is 'succeeded'.
     */
    protected function deferCustomThumbnail(PostChannel $postChannel, $post): ?string
    {
        if (! $post->hasYouTubeThumbnail()) {
            return null;
        }

        if ($this->resolveLocalThumbnailPath($post->youtube_thumbnail_path) === null) {
            $postChannel->markYouTubeThumbnailFailed(
                __('Custom thumbnail file was missing on disk. The video was published without a custom thumbnail.')
            );

            return __('Custom thumbnail file was missing on disk. The video was published without a custom thumbnail.');
        }

        $postChannel->markYouTubeThumbnailPending();

        Log::info('YouTube custom thumbnail deferred until processing finishes', [
            'post_id' => $post->id,
            'post_channel_id' => $postChannel->id,
        ]);

        return null;
    }

    protected function resolveLocalVideoPath(?string $videoPath): ?string
    {
        return $this->resolvePublicDiskPath($videoPath);
    }

    protected function resolveLocalThumbnailPath(?string $thumbnailPath): ?string
    {
        return $this->resolvePublicDiskPath($thumbnailPath);
    }

    protected function resolvePublicDiskPath(?string $relativePath): ?string
    {
        if (! $relativePath) {
            return null;
        }

        $fullPath = Storage::disk('public')->path($relativePath);

        if (is_readable($fullPath)) {
            return $fullPath;
        }

        // Fallback for environments without storage:link / public disk path quirks
        $alt = storage_path('app/public/'.$relativePath);

        return is_readable($alt) ? $alt : null;
    }

}
