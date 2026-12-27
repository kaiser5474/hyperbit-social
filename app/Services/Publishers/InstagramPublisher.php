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
            $retriedFetchFailure = false;

            if (! $containerId) {
                $containerResult = $this->createContainerWithOptionalFetchRetry($account, $post, $isReel);
                $containerId = $containerResult['id'];
                $postChannel->setContainer($containerId, 'IN_PROGRESS');
            }

            $statusPayload = $this->waitForContainerReady($containerId, $account->access_token, $isReel);
            $statusCode = $statusPayload['status_code'];
            $statusDetail = $statusPayload['status'];

            if (
                $isReel
                && $statusCode === 'ERROR'
                && $this->isInstagramFetchFailureDetail($statusDetail)
                && ! $retriedFetchFailure
            ) {
                Log::warning('Instagram Reel container fetch failed; retrying container creation once', [
                    'post_id' => $post->id,
                    'container_id' => $containerId,
                    'status' => $statusDetail,
                ]);

                $this->delayBeforeInstagramFetchRetry();
                $containerResult = $this->createContainer($account, $post);
                $containerId = $containerResult['id'];
                $postChannel->setContainer($containerId, 'IN_PROGRESS');
                $retriedFetchFailure = true;

                $statusPayload = $this->waitForContainerReady($containerId, $account->access_token, $isReel);
                $statusCode = $statusPayload['status_code'];
                $statusDetail = $statusPayload['status'];
            }

            if ($statusCode !== 'FINISHED') {
                if ($statusCode === 'IN_PROGRESS') {
                    return PublishResult::pending($containerId, $statusCode);
                }

                $messageDetail = is_string($statusDetail) && $statusDetail !== ''
                    ? $statusDetail
                    : $statusCode;

                if ($this->isInstagramFetchFailureDetail($messageDetail)) {
                    return PublishResult::failure(
                        __('Instagram could not fetch the video from our server (:detail). Hostinger may be rate-limiting Meta (HTTP 429). Ensure the video URL is publicly reachable over HTTPS and try again shortly.', ['detail' => $messageDetail]),
                        'CONTAINER_'.$statusCode
                    );
                }

                return PublishResult::failure(
                    __('Instagram media processing failed: :status', ['status' => $messageDetail]),
                    'CONTAINER_'.$statusCode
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

    /**
     * Create a media/Reels container. For Reels, retry once after a short delay when
     * Meta fails to fetch video_url (Hostinger often returns 429 to Meta's crawler).
     */
    protected function createContainerWithOptionalFetchRetry(
        SocialAccount $account,
        Post $post,
        bool $isReel
    ): array {
        try {
            return $this->createContainer($account, $post);
        } catch (MetaApiException $e) {
            if (! $isReel || ! $this->isInstagramFetchFailureDetail($e->getMessage())) {
                throw $e;
            }

            Log::warning('Instagram Reel container creation fetch failed; retrying once', [
                'account_id' => $account->platform_id,
                'error' => $e->getMessage(),
            ]);

            $this->delayBeforeInstagramFetchRetry();

            return $this->createContainer($account, $post);
        }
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
                shareToFeed: true,
                isAiGenerated: (bool) $post->is_ai_generated
            );
        }

        return $this->client->createInstagramMediaContainer(
            $account->platform_id,
            $account->access_token,
            $post->getPublicMediaUrl(),
            $post->content,
            isAiGenerated: (bool) $post->is_ai_generated
        );
    }

    /**
     * @return array{status_code: string, status: ?string}
     */
    protected function waitForContainerReady(string $containerId, string $accessToken, bool $isReel): array
    {
        $maxAttempts = $isReel ? self::REELS_MAX_POLL_ATTEMPTS : self::IMAGE_MAX_POLL_ATTEMPTS;
        $interval = $isReel ? self::REELS_POLL_INTERVAL_SECONDS : self::IMAGE_POLL_INTERVAL_SECONDS;

        // Avoid multi-minute sleeps in the test suite.
        if (app()->environment('testing')) {
            $interval = 0;
        }

        for ($i = 0; $i < $maxAttempts; $i++) {
            $status = $this->client->getInstagramContainerStatus($containerId, $accessToken);
            $statusCode = is_string($status['status_code'] ?? null)
                ? $status['status_code']
                : 'UNKNOWN';
            $statusDetail = is_string($status['status'] ?? null) ? $status['status'] : null;

            if ($statusCode === 'FINISHED') {
                return ['status_code' => 'FINISHED', 'status' => $statusDetail];
            }

            if (in_array($statusCode, ['ERROR', 'EXPIRED'], true)) {
                return ['status_code' => $statusCode, 'status' => $statusDetail];
            }

            if ($interval > 0) {
                sleep($interval);
            }
        }

        return ['status_code' => 'IN_PROGRESS', 'status' => null];
    }

    protected function isInstagramFetchFailureDetail(?string $detail): bool
    {
        if (! is_string($detail) || $detail === '') {
            return false;
        }

        $normalized = strtolower($detail);

        return str_contains($normalized, 'fetch')
            || str_contains($normalized, 'download')
            || str_contains($normalized, 'too many requests')
            || str_contains($normalized, '429')
            || str_contains($normalized, 'unable to fetch')
            || str_contains($normalized, 'could not fetch')
            || str_contains($normalized, 'video_url');
    }

    protected function delayBeforeInstagramFetchRetry(): void
    {
        if (app()->environment('testing')) {
            return;
        }

        sleep(3);
    }
}
