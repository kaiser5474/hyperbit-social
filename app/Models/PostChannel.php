<?php

namespace App\Models;

use Database\Factories\PostChannelFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PostChannel extends Model
{
    /** @use HasFactory<PostChannelFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PUBLISHING = 'publishing';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_FAILED = 'failed';

    public const YOUTUBE_THUMBNAIL_PENDING = 'pending';

    public const YOUTUBE_THUMBNAIL_APPLIED = 'applied';

    public const YOUTUBE_THUMBNAIL_FAILED = 'failed';

    protected $fillable = [
        'post_id',
        'social_account_id',
        'status',
        'platform_post_id',
        'permalink',
        'error_message',
        'error_code',
        'warning_message',
        'youtube_thumbnail_status',
        'youtube_thumbnail_attempts',
        'youtube_thumbnail_pending_since',
        'youtube_thumbnail_applied_at',
        'first_comment_id',
        'first_comment_error',
        'container_id',
        'container_status',
        'published_at',
        'insights_reach',
        'insights_views',
        'insights_likes',
        'insights_comments',
        'insights_shares',
        'insights_fetched_at',
        'insights_error',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'insights_fetched_at' => 'datetime',
            'insights_reach' => 'integer',
            'insights_views' => 'integer',
            'insights_likes' => 'integer',
            'insights_comments' => 'integer',
            'insights_shares' => 'integer',
            'youtube_thumbnail_attempts' => 'integer',
            'youtube_thumbnail_pending_since' => 'datetime',
            'youtube_thumbnail_applied_at' => 'datetime',
        ];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function socialAccount(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class);
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isPublishing(): bool
    {
        return $this->status === self::STATUS_PUBLISHING;
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    public function isFailed(): bool
    {
        return $this->status === self::STATUS_FAILED;
    }

    public function hasAnyInsightValue(): bool
    {
        return $this->insights_reach !== null
            || $this->insights_views !== null
            || $this->insights_likes !== null
            || $this->insights_comments !== null
            || $this->insights_shares !== null;
    }

    public function hasInsights(): bool
    {
        return $this->insights_fetched_at !== null && $this->insights_error === null;
    }

    public function markAsPublishing(): void
    {
        $this->update(['status' => self::STATUS_PUBLISHING]);
    }

    public function markAsPublished(
        string $platformPostId,
        ?string $permalink = null,
        ?string $warningMessage = null,
        ?string $firstCommentId = null,
        ?string $firstCommentError = null
    ): void {
        $this->update([
            'status' => self::STATUS_PUBLISHED,
            'platform_post_id' => $platformPostId,
            'permalink' => $permalink,
            'published_at' => now(),
            'error_message' => null,
            'error_code' => null,
            'warning_message' => $warningMessage,
            'first_comment_id' => $firstCommentId,
            'first_comment_error' => $firstCommentError,
        ]);
    }

    public function markYouTubeThumbnailPending(): void
    {
        $this->update([
            'youtube_thumbnail_status' => self::YOUTUBE_THUMBNAIL_PENDING,
            'youtube_thumbnail_attempts' => 0,
            'youtube_thumbnail_pending_since' => now(),
            'youtube_thumbnail_applied_at' => null,
        ]);
    }

    public function markYouTubeThumbnailApplied(): void
    {
        $this->update([
            'youtube_thumbnail_status' => self::YOUTUBE_THUMBNAIL_APPLIED,
            'youtube_thumbnail_applied_at' => now(),
            'warning_message' => null,
        ]);
    }

    public function markYouTubeThumbnailFailed(string $warning): void
    {
        $this->update([
            'youtube_thumbnail_status' => self::YOUTUBE_THUMBNAIL_FAILED,
            'warning_message' => $warning,
        ]);
    }

    public function markAsFailed(string $message, ?string $code = null): void
    {
        $this->update([
            'status' => self::STATUS_FAILED,
            'error_message' => $message,
            'error_code' => $code,
        ]);
    }

    public function setContainer(string $containerId, string $status): void
    {
        $this->update([
            'container_id' => $containerId,
            'container_status' => $status,
        ]);
    }

    /**
     * @param  array{reach: ?int, views: ?int, likes: ?int, comments: ?int, shares: ?int}  $metrics
     */
    public function storeInsights(array $metrics, ?string $note = null): void
    {
        $this->update([
            'insights_reach' => $metrics['reach'] ?? null,
            'insights_views' => $metrics['views'] ?? null,
            'insights_likes' => $metrics['likes'] ?? null,
            'insights_comments' => $metrics['comments'] ?? null,
            'insights_shares' => $metrics['shares'] ?? null,
            'insights_fetched_at' => now(),
            'insights_error' => $note,
        ]);
    }

    public function storeInsightsError(string $message): void
    {
        $this->update([
            'insights_fetched_at' => now(),
            'insights_error' => $message,
        ]);
    }
}
