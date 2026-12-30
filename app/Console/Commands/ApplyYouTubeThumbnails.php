<?php

namespace App\Console\Commands;

use App\Models\PostChannel;
use App\Services\Google\GoogleApiException;
use App\Services\Google\GoogleOAuthClient;
use App\Services\Google\YouTubeClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Applies deferred YouTube custom thumbnails.
 *
 * thumbnails.set called before a Short finishes processing returns 200
 * but is silently ignored, so YouTubePublisher only marks the thumbnail
 * pending and this command (every minute) applies it once
 * processingDetails.processingStatus is 'succeeded'.
 */
class ApplyYouTubeThumbnails extends Command
{
    protected $signature = 'posts:apply-youtube-thumbnails';

    protected $description = 'Apply pending YouTube custom thumbnails once video processing has finished';

    /** Give up (with a visible warning) after this many hours pending. */
    protected const MAX_PENDING_HOURS = 24;

    protected const BATCH_LIMIT = 20;

    public function __construct(
        protected GoogleOAuthClient $oauth,
        protected YouTubeClient $youtube
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $pending = PostChannel::query()
            ->where('youtube_thumbnail_status', PostChannel::YOUTUBE_THUMBNAIL_PENDING)
            ->where('status', PostChannel::STATUS_PUBLISHED)
            ->whereNotNull('platform_post_id')
            ->with(['post', 'socialAccount'])
            ->orderBy('youtube_thumbnail_pending_since')
            ->limit(self::BATCH_LIMIT)
            ->get();

        if ($pending->isEmpty()) {
            $this->info('No pending YouTube thumbnails.');

            return self::SUCCESS;
        }

        foreach ($pending as $postChannel) {
            $this->process($postChannel);
        }

        return self::SUCCESS;
    }

    protected function process(PostChannel $postChannel): void
    {
        $post = $postChannel->post;
        $videoId = (string) $postChannel->platform_post_id;

        if ($post === null || ! $post->hasYouTubeThumbnail()) {
            $postChannel->markYouTubeThumbnailFailed(
                __('Custom thumbnail could not be set: the post no longer has a thumbnail. The video was published successfully.')
            );

            return;
        }

        if ($this->isExpired($postChannel)) {
            $postChannel->markYouTubeThumbnailFailed(
                __('Custom thumbnail could not be set within :hours hours because YouTube did not finish processing the video. The video was published successfully.', [
                    'hours' => self::MAX_PENDING_HOURS,
                ])
            );
            Log::warning('YouTube deferred thumbnail expired', [
                'post_id' => $post->id,
                'post_channel_id' => $postChannel->id,
                'video_id' => $videoId,
                'attempts' => $postChannel->youtube_thumbnail_attempts,
            ]);

            return;
        }

        $thumbnailPath = $this->resolveLocalThumbnailPath($post->youtube_thumbnail_path);

        if ($thumbnailPath === null) {
            $postChannel->markYouTubeThumbnailFailed(
                __('Custom thumbnail file was missing on disk. The video was published without a custom thumbnail.')
            );

            return;
        }

        $postChannel->increment('youtube_thumbnail_attempts');

        try {
            $accessToken = $this->oauth->ensureValidAccessToken($postChannel->socialAccount);
            $processingStatus = $this->youtube->getProcessingStatus($accessToken, $videoId);

            if ($processingStatus === 'succeeded') {
                $this->youtube->setThumbnail(
                    $accessToken,
                    $videoId,
                    $thumbnailPath,
                    $this->guessThumbnailMimeType($thumbnailPath, $post->youtube_thumbnail_path)
                );
                $postChannel->markYouTubeThumbnailApplied();
                $this->info("Thumbnail applied for post #{$post->id} (video {$videoId}).");
                Log::info('YouTube deferred thumbnail applied', [
                    'post_id' => $post->id,
                    'post_channel_id' => $postChannel->id,
                    'video_id' => $videoId,
                    'attempts' => $postChannel->youtube_thumbnail_attempts,
                ]);

                return;
            }

            if (in_array($processingStatus, ['failed', 'terminated'], true)) {
                $postChannel->markYouTubeThumbnailFailed(
                    __('Custom thumbnail could not be set: YouTube reported video processing as :status. The video was published successfully.', [
                        'status' => $processingStatus,
                    ])
                );

                return;
            }

            // Still processing (or status unknown): retry next minute.
            $this->line("Post #{$post->id} still processing ({$processingStatus}); thumbnail stays pending.");
        } catch (GoogleApiException $e) {
            Log::warning('YouTube deferred thumbnail attempt failed', [
                'post_id' => $post->id,
                'post_channel_id' => $postChannel->id,
                'video_id' => $videoId,
                'error' => $e->getMessage(),
                'reason' => $e->getErrorReason(),
            ]);
            // Visible in the app while it keeps retrying; cleared on success.
            $postChannel->update([
                'warning_message' => __('Custom thumbnail is pending and will be retried: :error. The video was published successfully.', [
                    'error' => $e->getMessage(),
                ]),
            ]);
        } catch (\Throwable $e) {
            Log::warning('YouTube deferred thumbnail unexpected error', [
                'post_id' => $post->id,
                'post_channel_id' => $postChannel->id,
                'video_id' => $videoId,
                'error' => $e->getMessage(),
            ]);
            $postChannel->update([
                'warning_message' => __('Custom thumbnail is pending and will be retried: :error. The video was published successfully.', [
                    'error' => $e->getMessage(),
                ]),
            ]);
        }
    }

    protected function isExpired(PostChannel $postChannel): bool
    {
        $since = $postChannel->youtube_thumbnail_pending_since;

        return $since !== null && $since->lt(now()->subHours(self::MAX_PENDING_HOURS));
    }

    protected function resolveLocalThumbnailPath(?string $thumbnailPath): ?string
    {
        if (! $thumbnailPath) {
            return null;
        }

        $fullPath = Storage::disk('public')->path($thumbnailPath);

        if (is_readable($fullPath)) {
            return $fullPath;
        }

        // Fallback for environments without storage:link / public disk path quirks
        $alt = storage_path('app/public/'.$thumbnailPath);

        return is_readable($alt) ? $alt : null;
    }

    protected function guessThumbnailMimeType(string $absolutePath, ?string $relativePath): string
    {
        $extension = strtolower(pathinfo($relativePath ?: $absolutePath, PATHINFO_EXTENSION));

        return match ($extension) {
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            default => mime_content_type($absolutePath) ?: 'image/jpeg',
        };
    }
}
