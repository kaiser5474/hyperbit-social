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

            $aiLabelWarning = $this->applyAiLabelIfNeeded($post, $account, $platformPostId);

            [$firstCommentId, $firstCommentError, $commentWarning] = $this->publishFirstCommentIfNeeded(
                $post,
                $account,
                $platformPostId
            );

            $warningMessage = implode(' ', array_filter([$aiLabelWarning, $commentWarning])) ?: null;

            Log::info('Published to Facebook Page', [
                'post_id' => $post->id,
                'page_id' => $account->platform_id,
                'platform_post_id' => $platformPostId,
                'as_reel' => $post->hasVideo(),
                'ai_label_warning' => $aiLabelWarning,
                'first_comment_id' => $firstCommentId,
                'first_comment_error' => $firstCommentError,
            ]);

            return PublishResult::success(
                $platformPostId,
                $permalink,
                $warningMessage,
                $firstCommentId,
                $firstCommentError
            );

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
            $localPath,
            (bool) $post->is_ai_generated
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
     * Comments must target the feed story id (`post_id`), not the photo object id.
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

    /**
     * Reels carry the AI label in their publish request; text and photo posts are
     * labeled right after publishing. A failure never fails the already live post.
     */
    protected function applyAiLabelIfNeeded(Post $post, SocialAccount $account, string $platformPostId): ?string
    {
        if (! $post->is_ai_generated || $post->hasVideo()) {
            return null;
        }

        try {
            $this->client->labelFacebookPostAsAiGenerated($platformPostId, $account->access_token);

            return null;
        } catch (\Exception $e) {
            Log::warning('Facebook AI label failed after successful publish', [
                'post_id' => $post->id,
                'page_id' => $account->platform_id,
                'platform_post_id' => $platformPostId,
                'error' => $e->getMessage(),
                'code' => $e->getCode(),
            ]);

            return __('Published without the AI label; add it manually on Facebook: :detail', [
                'detail' => $e instanceof MetaApiException ? $e->getUserFriendlyMessage() : $e->getMessage(),
            ]);
        }
    }

    /**
     * @return array{0: ?string, 1: ?string, 2: ?string} [commentId, commentError, warningMessage]
     */
    protected function publishFirstCommentIfNeeded(
        Post $post,
        SocialAccount $account,
        string $platformPostId
    ): array {
        $message = is_string($post->first_comment) ? trim($post->first_comment) : '';

        if ($message === '') {
            return [null, null, null];
        }

        try {
            $result = $this->client->commentOnFacebookPost(
                $platformPostId,
                $account->access_token,
                $message
            );

            $commentId = $result['id'] ?? null;

            if (! is_string($commentId) || $commentId === '') {
                $error = __('Facebook accepted the post but did not return a first comment ID.');

                Log::warning('Facebook first comment missing id', [
                    'post_id' => $post->id,
                    'page_id' => $account->platform_id,
                    'platform_post_id' => $platformPostId,
                    'response' => $result,
                ]);

                return [null, $error, $error];
            }

            return [$commentId, null, null];
        } catch (MetaApiException $e) {
            $error = __('First comment could not be published: :detail', [
                'detail' => $e->getUserFriendlyMessage(),
            ]);

            Log::warning('Facebook first comment failed after successful publish', [
                'post_id' => $post->id,
                'page_id' => $account->platform_id,
                'platform_post_id' => $platformPostId,
                'error' => $e->getMessage(),
                'code' => $e->getCode(),
            ]);

            return [null, $error, $error];
        } catch (\Exception $e) {
            $error = __('First comment could not be published: :detail', [
                'detail' => $e->getMessage(),
            ]);

            Log::warning('Facebook first comment unexpected error', [
                'post_id' => $post->id,
                'page_id' => $account->platform_id,
                'platform_post_id' => $platformPostId,
                'error' => $e->getMessage(),
            ]);

            return [null, $error, $error];
        }
    }
}
