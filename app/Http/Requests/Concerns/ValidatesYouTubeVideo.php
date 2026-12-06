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
}
