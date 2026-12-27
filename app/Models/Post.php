<?php

namespace App\Models;

use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Post extends Model
{
    /** @use HasFactory<PostFactory> */
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_PUBLISHING = 'publishing';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELLED = 'cancelled';

    public const MAX_RETRIES = 3;

    protected $fillable = [
        'user_id',
        'content',
        'first_comment',
        'is_ai_generated',
        'media_path',
        'media_type',
        'media_url',
        'video_path',
        'video_type',
        'video_url',
        'youtube_title',
        'youtube_privacy',
        'youtube_tags',
        'youtube_made_for_kids',
        'youtube_thumbnail_path',
        'youtube_thumbnail_url',
        'scheduled_at',
        'timezone',
        'status',
        'published_at',
        'retry_count',
        'last_retry_at',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'published_at' => 'datetime',
            'last_retry_at' => 'datetime',
            'youtube_tags' => 'array',
            'is_ai_generated' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function channels(): BelongsToMany
    {
        return $this->belongsToMany(SocialAccount::class, 'post_channels')
            ->withPivot(['status', 'platform_post_id', 'permalink', 'error_message', 'error_code', 'container_id', 'container_status', 'published_at'])
            ->withTimestamps();
    }

    public function postChannels(): HasMany
    {
        return $this->hasMany(PostChannel::class);
    }

    public function scopeScheduled($query)
    {
        return $query->where('status', self::STATUS_SCHEDULED);
    }

    public function scopeDueForPublishing($query)
    {
        return $query->where(function ($q) {
            $q->where(function ($scheduled) {
                $scheduled->where('status', self::STATUS_SCHEDULED)
                    ->where('scheduled_at', '<=', now());
            })->orWhere(function ($publishing) {
                // Resume in-progress posts after a short grace period so an
                // in-flight worker is not claimed again immediately.
                $publishing->where('status', self::STATUS_PUBLISHING)
                    ->where('updated_at', '<=', now()->subSeconds(45));
            });
        });
    }

    public function scopeForUser($query, User $user)
    {
        return $query->where('user_id', $user->id);
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isScheduled(): bool
    {
        return $this->status === self::STATUS_SCHEDULED;
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    public function isFailed(): bool
    {
        return $this->status === self::STATUS_FAILED;
    }

    public function canBeEdited(): bool
    {
        return in_array($this->status, [self::STATUS_DRAFT, self::STATUS_SCHEDULED]);
    }

    public function canBeCancelled(): bool
    {
        return $this->status === self::STATUS_SCHEDULED;
    }

    public function canRetry(): bool
    {
        return $this->status === self::STATUS_FAILED && $this->retry_count < self::MAX_RETRIES;
    }

    public function hasMedia(): bool
    {
        return ! empty($this->media_path);
    }

    public function hasVideo(): bool
    {
        return ! empty($this->video_path);
    }

    public function hasYouTubeThumbnail(): bool
    {
        return ! empty($this->youtube_thumbnail_path);
    }

    public function getPublicMediaUrl(): ?string
    {
        if (! $this->hasMedia()) {
            return null;
        }

        return $this->media_url ?: url('storage/'.$this->media_path);
    }

    public function getPublicVideoUrl(): ?string
    {
        if (! $this->hasVideo()) {
            return null;
        }

        return $this->video_url ?: url('storage/'.$this->video_path);
    }

    public function getPublicYouTubeThumbnailUrl(): ?string
    {
        if (! $this->hasYouTubeThumbnail()) {
            return null;
        }

        return $this->youtube_thumbnail_url ?: url('storage/'.$this->youtube_thumbnail_path);
    }

    public function getYouTubeTitle(): string
    {
        if (! empty($this->youtube_title)) {
            return $this->youtube_title;
        }

        $firstLine = strtok($this->content, "\n");

        return mb_substr(trim($firstLine), 0, 100);
    }

    /**
     * Resolve made-for-kids for YouTube: post override > channel default > false.
     * Null on the post means "use the channel default".
     */
    public function resolveYouTubeMadeForKids(?SocialAccount $account = null): bool
    {
        $raw = $this->attributes['youtube_made_for_kids'] ?? null;

        if ($raw !== null && $raw !== '') {
            return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
        }

        if ($account !== null) {
            return (bool) $account->youtube_made_for_kids;
        }

        return false;
    }

    /**
     * Nullable raw value for forms/API (null = inherit channel default).
     */
    public function getYouTubeMadeForKidsOverride(): ?bool
    {
        $raw = $this->attributes['youtube_made_for_kids'] ?? null;

        if ($raw === null || $raw === '') {
            return null;
        }

        return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
    }

    public function markAsPublishing(): void
    {
        $this->update(['status' => self::STATUS_PUBLISHING]);
    }

    public function markAsPublished(): void
    {
        $this->update([
            'status' => self::STATUS_PUBLISHED,
            'published_at' => now(),
        ]);
    }

    public function markAsFailed(): void
    {
        $this->update([
            'status' => self::STATUS_FAILED,
            'retry_count' => $this->retry_count + 1,
            'last_retry_at' => now(),
        ]);
    }

    public function cancel(): void
    {
        $this->update(['status' => self::STATUS_CANCELLED]);
    }

    public function getScheduledAtInUserTimezone(): ?string
    {
        if (! $this->scheduled_at) {
            return null;
        }

        return $this->scheduled_at->setTimezone($this->timezone)->format('Y-m-d\TH:i');
    }

    public function getStatusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_DRAFT => __('Draft'),
            self::STATUS_SCHEDULED => __('Status: scheduled'),
            self::STATUS_PUBLISHING => __('Status: publishing'),
            self::STATUS_PUBLISHED => __('Status: published'),
            self::STATUS_FAILED => __('Status: failed'),
            self::STATUS_CANCELLED => __('Status: cancelled'),
            default => ucfirst((string) $this->status),
        };
    }

    public function getStatusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_DRAFT => 'bg-gray-100 text-gray-800',
            self::STATUS_SCHEDULED => 'bg-blue-100 text-blue-800',
            self::STATUS_PUBLISHING => 'bg-yellow-100 text-yellow-800',
            self::STATUS_PUBLISHED => 'bg-green-100 text-green-800',
            self::STATUS_FAILED => 'bg-red-100 text-red-800',
            self::STATUS_CANCELLED => 'bg-gray-100 text-gray-500',
            default => 'bg-gray-100 text-gray-800',
        };
    }
}
