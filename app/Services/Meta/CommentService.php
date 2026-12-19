<?php

namespace App\Services\Meta;

use App\Models\SocialAccount;
use InvalidArgumentException;

class CommentService
{
    public function __construct(
        protected MetaGraphClient $client
    ) {}

    /**
     * @param  array{limit?: int, after?: string, before?: string, include_replies?: bool}  $options
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public function listComments(SocialAccount $account, string $platformPostId, array $options = []): array
    {
        $this->assertSupportsComments($account);
        $platformPostId = $this->normalizePlatformPostId($platformPostId);

        $raw = match ($account->platform) {
            SocialAccount::PLATFORM_FACEBOOK_PAGE => $this->client->getFacebookPostComments(
                $platformPostId,
                $account->access_token,
                $options
            ),
            SocialAccount::PLATFORM_INSTAGRAM_BUSINESS => $this->client->getInstagramMediaComments(
                $platformPostId,
                $account->access_token,
                $options
            ),
            default => throw new InvalidArgumentException('Unsupported platform for comments.'),
        };

        $comments = array_map(
            fn (array $item) => $this->normalizeComment($item, $account->platform),
            is_array($raw['data'] ?? null) ? $raw['data'] : []
        );

        return [
            'data' => $comments,
            'meta' => [
                'platform' => $account->platform,
                'platform_post_id' => $platformPostId,
                'channel_id' => $account->id,
                'paging' => $this->normalizePaging($raw['paging'] ?? null),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function createComment(SocialAccount $account, string $platformPostId, string $message): array
    {
        $this->assertSupportsComments($account);
        $platformPostId = $this->normalizePlatformPostId($platformPostId);
        $message = trim($message);

        if ($message === '') {
            throw new InvalidArgumentException('Comment message is required.');
        }

        $raw = match ($account->platform) {
            SocialAccount::PLATFORM_FACEBOOK_PAGE => $this->client->commentOnFacebookPost(
                $platformPostId,
                $account->access_token,
                $message
            ),
            SocialAccount::PLATFORM_INSTAGRAM_BUSINESS => $this->client->commentOnInstagramMedia(
                $platformPostId,
                $account->access_token,
                $message
            ),
            default => throw new InvalidArgumentException('Unsupported platform for comments.'),
        };

        return $this->normalizeCreatedComment($raw, $account->platform, $message);
    }

    /**
     * @return array<string, mixed>
     */
    public function replyToComment(SocialAccount $account, string $commentId, string $message): array
    {
        $this->assertSupportsComments($account);
        $commentId = trim($commentId);
        $message = trim($message);

        if ($commentId === '') {
            throw new InvalidArgumentException('Comment ID is required.');
        }

        if ($message === '') {
            throw new InvalidArgumentException('Comment message is required.');
        }

        $raw = match ($account->platform) {
            SocialAccount::PLATFORM_FACEBOOK_PAGE => $this->client->replyToFacebookComment(
                $commentId,
                $account->access_token,
                $message
            ),
            SocialAccount::PLATFORM_INSTAGRAM_BUSINESS => $this->client->replyToInstagramComment(
                $commentId,
                $account->access_token,
                $message
            ),
            default => throw new InvalidArgumentException('Unsupported platform for comments.'),
        };

        $normalized = $this->normalizeCreatedComment($raw, $account->platform, $message);
        $normalized['parent_id'] = $commentId;

        return $normalized;
    }

    public function supportsComments(SocialAccount $account): bool
    {
        return $account->isFacebookPage() || $account->isInstagram();
    }

    protected function assertSupportsComments(SocialAccount $account): void
    {
        if (! $this->supportsComments($account)) {
            throw new InvalidArgumentException(
                'Comments are only supported for Facebook Pages and Instagram Business accounts.'
            );
        }
    }

    protected function normalizePlatformPostId(string $platformPostId): string
    {
        $platformPostId = trim($platformPostId);

        if ($platformPostId === '') {
            throw new InvalidArgumentException('Platform post ID is required.');
        }

        return $platformPostId;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    public function normalizeComment(array $item, string $platform): array
    {
        $isFacebook = $platform === SocialAccount::PLATFORM_FACEBOOK_PAGE;

        $message = $isFacebook
            ? (is_string($item['message'] ?? null) ? $item['message'] : null)
            : (is_string($item['text'] ?? null) ? $item['text'] : null);

        $createdAt = $isFacebook
            ? ($item['created_time'] ?? null)
            : ($item['timestamp'] ?? null);

        $author = $this->normalizeAuthor($item, $isFacebook);

        $replies = [];
        $nested = $isFacebook
            ? ($item['comments']['data'] ?? null)
            : ($item['replies']['data'] ?? null);

        if (is_array($nested)) {
            foreach ($nested as $reply) {
                if (is_array($reply)) {
                    $replies[] = $this->normalizeComment($reply, $platform);
                }
            }
        }

        $replyCount = $isFacebook
            ? ($item['comment_count'] ?? ($item['comments']['summary']['total_count'] ?? count($replies)))
            : count($replies);

        return [
            'id' => isset($item['id']) && is_string($item['id']) ? $item['id'] : (string) ($item['id'] ?? ''),
            'message' => $message,
            'author' => $author,
            'created_at' => is_string($createdAt) ? $createdAt : null,
            'like_count' => isset($item['like_count']) ? (int) $item['like_count'] : null,
            'reply_count' => is_numeric($replyCount) ? (int) $replyCount : count($replies),
            'platform' => $platform,
            'replies' => $replies,
            'raw' => [
                'from' => $item['from'] ?? null,
                'username' => $item['username'] ?? null,
                'comment_count' => $item['comment_count'] ?? null,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    protected function normalizeCreatedComment(array $raw, string $platform, string $message): array
    {
        $id = isset($raw['id']) && (is_string($raw['id']) || is_numeric($raw['id']))
            ? (string) $raw['id']
            : '';

        return [
            'id' => $id,
            'message' => $message,
            'author' => null,
            'created_at' => null,
            'like_count' => null,
            'reply_count' => 0,
            'platform' => $platform,
            'replies' => [],
            'raw' => $raw,
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{id: ?string, name: ?string, username: ?string}|null
     */
    protected function normalizeAuthor(array $item, bool $isFacebook): ?array
    {
        if ($isFacebook) {
            $from = is_array($item['from'] ?? null) ? $item['from'] : null;

            if ($from === null) {
                return null;
            }

            return [
                'id' => isset($from['id']) ? (string) $from['id'] : null,
                'name' => isset($from['name']) && is_string($from['name']) ? $from['name'] : null,
                'username' => null,
            ];
        }

        $username = isset($item['username']) && is_string($item['username']) ? $item['username'] : null;

        if ($username === null) {
            return null;
        }

        return [
            'id' => null,
            'name' => null,
            'username' => $username,
        ];
    }

    /**
     * @return array{cursors: array{before: ?string, after: ?string}, next: ?string, previous: ?string}|null
     */
    protected function normalizePaging(mixed $paging): ?array
    {
        if (! is_array($paging)) {
            return null;
        }

        $cursors = is_array($paging['cursors'] ?? null) ? $paging['cursors'] : [];

        return [
            'cursors' => [
                'before' => isset($cursors['before']) && is_string($cursors['before']) ? $cursors['before'] : null,
                'after' => isset($cursors['after']) && is_string($cursors['after']) ? $cursors['after'] : null,
            ],
            'next' => isset($paging['next']) && is_string($paging['next']) ? $paging['next'] : null,
            'previous' => isset($paging['previous']) && is_string($paging['previous']) ? $paging['previous'] : null,
        ];
    }
}
