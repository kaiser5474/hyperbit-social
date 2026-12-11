<?php

namespace App\Http\Requests\Concerns;

use App\Models\SocialAccount;
use Illuminate\Validation\Validator;

trait ValidatesYouTubeVideo
{
    protected function hasYouTubeChannel(array $channelIds): bool
    {
        if (empty($channelIds)) {
            return false;
        }

        return SocialAccount::whereIn('id', $channelIds)
            ->where('platform', SocialAccount::PLATFORM_YOUTUBE)
            ->exists();
    }

    protected function validateYouTubeRequiresVideo(
        Validator $validator,
        array $channelIds,
        bool $hasVideo,
        string $errorKey = 'video'
    ): void {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        if ($this->hasYouTubeChannel($channelIds) && ! $hasVideo) {
            $validator->errors()->add(
                $errorKey,
                __('YouTube posts require a video. Text or image-only posts cannot target a YouTube channel.')
            );
        }
    }

    protected function validateYouTubeTitle(Validator $validator, array $channelIds): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        if (! $this->hasYouTubeChannel($channelIds)) {
            return;
        }

        $title = $this->input('youtube_title');

        if (filled($title) && mb_strlen($title) > 100) {
            $validator->errors()->add(
                'youtube_title',
                __('YouTube title cannot exceed 100 characters.')
            );
        }

        // Title defaults from content first line; ensure content can produce one
        if (! filled($title)) {
            $content = trim((string) $this->input('content', ''));
            $firstLine = strtok($content, "\n");
            if (! is_string($firstLine) || trim($firstLine) === '') {
                $validator->errors()->add(
                    'youtube_title',
                    __('YouTube requires a title. Enter a youtube_title or content with a non-empty first line.')
                );
            }
        }
    }

    protected function validateYouTubePrivacy(Validator $validator, array $channelIds): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        if (! $this->hasYouTubeChannel($channelIds)) {
            return;
        }

        $privacy = $this->input('youtube_privacy', 'public');

        if (! in_array($privacy, ['public', 'unlisted', 'private'], true)) {
            $validator->errors()->add(
                'youtube_privacy',
                __('YouTube privacy must be public, unlisted, or private.')
            );
        }
    }

    protected function validateYouTubeMadeForKids(Validator $validator, array $channelIds): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        if (! $this->has($this->youtubeMadeForKidsInputKey())) {
            return;
        }

        $value = $this->input($this->youtubeMadeForKidsInputKey());

        if ($value === null || $value === '') {
            return;
        }

        if (! is_bool($value) && ! in_array($value, [0, 1, '0', '1', true, false, 'true', 'false'], true)) {
            $validator->errors()->add(
                $this->youtubeMadeForKidsInputKey(),
                __('youtube_made_for_kids must be a boolean.')
            );
        }
    }

    protected function validateYouTubeThumbnailExclusive(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        $fileKey = $this->youtubeThumbnailFileInputKey();
        $urlKey = $this->youtubeThumbnailUrlInputKey();

        if ($this->hasFile($fileKey) && filled($this->input($urlKey))) {
            $validator->errors()->add(
                $fileKey,
                __('Provide either thumbnail or thumbnail_url, not both.')
            );
        }
    }

    protected function youtubeMadeForKidsInputKey(): string
    {
        return 'youtube_made_for_kids';
    }

    protected function youtubeThumbnailFileInputKey(): string
    {
        return 'thumbnail';
    }

    protected function youtubeThumbnailUrlInputKey(): string
    {
        return 'thumbnail_url';
    }

    /**
     * Null means inherit the channel default; true/false override it.
     */
    public function parsedYouTubeMadeForKids(): ?bool
    {
        if (! $this->has($this->youtubeMadeForKidsInputKey())) {
            return null;
        }

        $value = $this->input($this->youtubeMadeForKidsInputKey());

        if ($value === null || $value === '') {
            return null;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? (bool) $value;
    }
}
