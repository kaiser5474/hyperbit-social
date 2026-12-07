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
use Illuminate\Support\Facades\Storage;

class FacebookPagePublisher implements PublisherInterface
{
    public function __construct(
        protected MetaGraphClient $client
    ) {}

    public function supports(SocialAccount $account): bool
    {
        return $account->platform === SocialAccount::PLATFORM_FACEBOOK_PAGE;
    }

    public function publish(PostChannel $postChannel): PublishResult
    {
        $post = $postChannel->post;
        $account = $postChannel->socialAccount;

        try {
            $postChannel->markAsPublishing();

            if ($post->hasVideo()) {
                $result = $this->publishWithReel($account, $post);
                $platformPostId = $result['video_id'] ?? null;

                if (! is_string($platformPostId) || $platformPostId === '') {
                    return PublishResult::failure('No video ID returned from Facebook Reel publish');
                }

                $permalink = $this->client->getPostPermalink($platformPostId, $account->access_token)
                    ?: 'https://www.facebook.com/reel/'.$platformPostId;
            } elseif ($post->hasMedia()) {
                $result = $this->publishWithPhoto($account, $post->content, $post->getPublicMediaUrl());
                $platformPostId = $this->facebookFeedPostId($result, requireFeedStory: true);

                if (! $platformPostId) {
                    return PublishResult::failure(
                        __('Facebook uploaded the photo but did not create a public Page feed post.')
                    );
                }

                $permalink = $this->client->getPostPermalink($platformPostId, $account->access_token);
            } else {
                $result = $this->publishText($account, $post->content);
                $platformPostId = $this->facebookFeedPostId($result, requireFeedStory: false);

                if (! $platformPostId) {
                    return PublishResult::failure('No post ID returned from Facebook');
                }

                $permalink = $this->client->getPostPermalink($platformPostId, $account->access_token);
            }

            $account->markAsUsed();

            Log::info('Published to Facebook Page', [
                'post_id' => $post->id,
                'page_id' => $account->platform_id,
                'platform_post_id' => $platformPostId,
                'as_reel' => $post->hasVideo(),
            ]);

            return PublishResult::success($platformPostId, $permalink);

        } catch (MetaApiException $e) {
            Log::error('Facebook publish failed', [
                'post_id' => $post->id,
                'page_id' => $account->platform_id,
                'error' => $e->getMessage(),
                'code' => $e->getCode(),
            ]);

            $account->markError($e->getMessage());

            return PublishResult::failure($e->getUserFriendlyMessage(), (string) $e->getCode());

        } catch (\Exception $e) {
            Log::error('Facebook publish unexpected error', [
                'post_id' => $post->id,
                'error' => $e->getMessage(),
            ]);

            return PublishResult::failure($e->getMessage());
        }
    }

    public function getPlatformName(): string
    {
        return 'Facebook Page';
    }

    protected function publishText(SocialAccount $account, string $message): array
    {
        return $this->client->publishToFacebookFeed(
            $account->platform_id,
            $account->access_token,
            $message
        );
    }

    protected function publishWithPhoto(SocialAccount $account, string $message, string $imageUrl): array
    {
        $result = $this->client->publishPhotoToFacebook(
            $account->platform_id,
            $account->access_token,
            $imageUrl,
            $message
        );

        if ($this->facebookFeedPostId($result, requireFeedStory: true)) {
            return $result;
        }

        $photoId = isset($result['id']) && is_string($result['id']) && $result['id'] !== ''
            ? $result['id']
            : null;

        if ($photoId === null) {
            return $result;
        }

        Log::warning('Facebook photo had no feed post_id; attaching it to the Page feed', [
            'page_id' => $account->platform_id,
            'photo_id' => $photoId,
        ]);

        $feed = $this->client->publishPhotoStoryToFacebookFeed(
            $account->platform_id,
            $account->access_token,
            $photoId,
            $message
        );

        return [
            'id' => $feed['id'] ?? $photoId,
            'post_id' => $feed['id'] ?? $feed['post_id'] ?? null,
        ];
    }

    protected function publishWithReel(SocialAccount $account, Post $post): array
    {
        $publicUrl = $post->getPublicVideoUrl();
        $localPath = $this->resolveLocalVideoPath($post->video_path);

        if ((! is_string($publicUrl) || $publicUrl === '') && $localPath === null) {
            throw new MetaApiException(
                'Video file not found for Facebook Reel publish. Please re-upload the video.',
                400
            );
        }

        return $this->client->publishFacebookReel(
            $account->platform_id,
            $account->access_token,
            $post->content,
            $publicUrl,
            $localPath
        );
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

        $alt = storage_path('app/public/'.$videoPath);

        return is_readable($alt) ? $alt : null;
    }

    /**
     * Graph /photos returns `id` (photo object) and `post_id` (Page feed story).
     * The photo id is not a public feed URL and can be unpublished/unavailable.
     */
    protected function facebookFeedPostId(array $result, bool $requireFeedStory): ?string
    {
        $feedPostId = $result['post_id'] ?? null;

        if (is_string($feedPostId) && $feedPostId !== '') {
            return $feedPostId;
        }

        if ($requireFeedStory) {
            return null;
        }

        $id = $result['id'] ?? null;

        return is_string($id) && $id !== '' ? $id : null;
    }
}
