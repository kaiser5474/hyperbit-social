<?php

namespace App\Services\Publishers;

use App\Contracts\PublisherInterface;
use App\Contracts\PublishResult;
use App\Models\Post;
use App\Models\PostChannel;
use App\Models\SocialAccount;
use App\Services\Meta\MetaApiException;
use App\Services\Meta\MetaGraphClient;
use Illuminate\Support\Facades\Log;

class InstagramPublisher implements PublisherInterface
{
    // Keep sync image publish short; cron resumes pending containers.
    protected const IMAGE_MAX_POLL_ATTEMPTS = 3;

    protected const IMAGE_POLL_INTERVAL_SECONDS = 2;

    // Reels processing often needs longer; stay under a ~360s shared-hosting budget.
    protected const REELS_MAX_POLL_ATTEMPTS = 48;

    protected const REELS_POLL_INTERVAL_SECONDS = 5;

    public function __construct(
        protected MetaGraphClient $client
    ) {}

    public function supports(SocialAccount $account): bool
    {
        return $account->platform === SocialAccount::PLATFORM_INSTAGRAM_BUSINESS;
    }

    public function publish(PostChannel $postChannel): PublishResult
    {
        $post = $postChannel->post;
        $account = $postChannel->socialAccount;

        if (! $post->hasVideo() && ! $post->hasMedia()) {
            return PublishResult::failure(
                __('Instagram requires an image or video.'),
                'MEDIA_REQUIRED'
            );
        }

        try {
            $postChannel->markAsPublishing();

            $containerId = $postChannel->container_id;
            $isReel = $post->hasVideo();

            if (! $containerId) {
                $containerResult = $this->createContainer($account, $post);
                $containerId = $containerResult['id'];
                $postChannel->setContainer($containerId, 'IN_PROGRESS');
            }

            $status = $this->waitForContainerReady($containerId, $account->access_token, $isReel);

            if ($status !== 'FINISHED') {
                if ($status === 'IN_PROGRESS') {
                    return PublishResult::pending($containerId, $status);
                }

                return PublishResult::failure(
                    __('Instagram media processing failed: :status', ['status' => $status]),
                    'CONTAINER_'.$status
                );
            }

            $publishResult = $this->client->publishInstagramMedia(
                $account->platform_id,
                $account->access_token,
                $containerId
            );

            $platformPostId = $publishResult['id'] ?? null;

            if (! $platformPostId) {
                return PublishResult::failure('No media ID returned from Instagram');
            }

            $permalink = $this->client->getInstagramMediaPermalink(
                $platformPostId,
                $account->access_token
            );

            $account->markAsUsed();

            Log::info('Published to Instagram', [
                'post_id' => $post->id,
                'account_id' => $account->platform_id,
                'platform_post_id' => $platformPostId,
                'permalink' => $permalink,
                'as_reel' => $isReel,
            ]);

            return PublishResult::success($platformPostId, $permalink);

        } catch (MetaApiException $e) {
            Log::error('Instagram publish failed', [
                'post_id' => $post->id,
                'account_id' => $account->platform_id,
                'error' => $e->getMessage(),
                'code' => $e->getCode(),
            ]);

            $account->markError($e->getMessage());

            return PublishResult::failure($e->getUserFriendlyMessage(), (string) $e->getCode());

        } catch (\Exception $e) {
            Log::error('Instagram publish unexpected error', [
                'post_id' => $post->id,
                'error' => $e->getMessage(),
            ]);

            return PublishResult::failure($e->getMessage());
        }
    }

    public function getPlatformName(): string
    {
        return 'Instagram';
    }

    protected function createContainer(SocialAccount $account, Post $post): array
    {
        if ($post->hasVideo()) {
            $videoUrl = $post->getPublicVideoUrl();

            if (! is_string($videoUrl) || $videoUrl === '') {
                throw new MetaApiException(
                    'A public HTTPS video URL is required to publish an Instagram Reel.',
                    400
                );
            }

            return $this->client->createInstagramReelsContainer(
                $account->platform_id,
                $account->access_token,
                $videoUrl,
                $post->content,
                shareToFeed: true
            );
        }

        return $this->client->createInstagramMediaContainer(
            $account->platform_id,
            $account->access_token,
            $post->getPublicMediaUrl(),
            $post->content
        );
    }

    protected function waitForContainerReady(string $containerId, string $accessToken, bool $isReel): string
    {
        $maxAttempts = $isReel ? self::REELS_MAX_POLL_ATTEMPTS : self::IMAGE_MAX_POLL_ATTEMPTS;
        $interval = $isReel ? self::REELS_POLL_INTERVAL_SECONDS : self::IMAGE_POLL_INTERVAL_SECONDS;

        // Avoid multi-minute sleeps in the test suite.
        if (app()->environment('testing')) {
            $interval = 0;
        }

        for ($i = 0; $i < $maxAttempts; $i++) {
            $status = $this->client->getInstagramContainerStatus($containerId, $accessToken);
            $statusCode = $status['status_code'] ?? 'UNKNOWN';

            if ($statusCode === 'FINISHED') {
                return 'FINISHED';
            }

            if (in_array($statusCode, ['ERROR', 'EXPIRED'], true)) {
                return $statusCode;
            }

            if ($interval > 0) {
                sleep($interval);
            }
        }

        return 'IN_PROGRESS';
    }
}
