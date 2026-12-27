<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizesAiLabel;
use App\Http\Requests\Concerns\ValidatesYouTubeVideo;
use App\Models\SocialAccount;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class StoreApiPostRequest extends FormRequest
{
    use NormalizesAiLabel;
    use ValidatesYouTubeVideo;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'content' => ['required', 'string', 'max:63206'],
            'first_comment' => ['nullable', 'string', 'max:8000'],
            'is_ai_generated' => ['nullable', 'boolean'],
            'channel_ids' => ['required', 'array', 'min:1'],
            'channel_ids.*' => ['required', 'integer'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,gif', 'max:10240'],
            'image_url' => ['nullable', 'url', 'max:2048'],
            'video' => ['nullable', 'file', 'mimetypes:video/mp4,video/quicktime,video/x-msvideo,video/webm,video/x-matroska', 'max:102400'],
            'video_url' => ['nullable', 'url', 'max:2048'],
            'youtube_title' => ['nullable', 'string', 'max:100'],
            'youtube_privacy' => ['nullable', 'in:public,unlisted,private'],
            'youtube_tags' => ['nullable'],
            'youtube_made_for_kids' => ['nullable', 'boolean'],
            'thumbnail' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:2048'],
            'thumbnail_url' => ['nullable', 'url', 'max:2048'],
            'scheduled_at' => ['nullable', 'date'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeAiLabel();

        $validIds = $this->user()
            ->activeSocialAccounts()
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $raw = $this->input('channel_ids', []);

        if (! is_array($raw)) {
            $raw = $raw === null || $raw === '' ? [] : [$raw];
        }

        $selected = collect($raw)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0 && in_array($id, $validIds, true))
            ->unique()
            ->values()
            ->all();

        $this->merge(['channel_ids' => $selected]);

        if (! $this->filled('youtube_privacy')) {
            $this->merge(['youtube_privacy' => 'public']);
        }

        if ($this->has('first_comment') && ! is_string($this->input('first_comment'))) {
            $this->merge(['first_comment' => null]);
        } elseif ($this->filled('first_comment')) {
            $trimmed = trim((string) $this->input('first_comment'));
            $this->merge(['first_comment' => $trimmed === '' ? null : $trimmed]);
        }

        // Normalize tags from comma-separated string or array
        $tags = $this->input('youtube_tags');
        if (is_string($tags)) {
            $this->merge([
                'youtube_tags' => collect(explode(',', $tags))
                    ->map(fn ($t) => trim($t))
                    ->filter()
                    ->unique()
                    ->take(15)
                    ->values()
                    ->all(),
            ]);
        } elseif (is_array($tags)) {
            $this->merge([
                'youtube_tags' => collect($tags)
                    ->map(fn ($t) => is_string($t) ? trim($t) : '')
                    ->filter()
                    ->unique()
                    ->take(15)
                    ->values()
                    ->all(),
            ]);
        }
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $this->validateInstagramRequiresMedia($validator);
            $this->validateContentLengthPerPlatform($validator);
            $this->validateYouTubeApiFields($validator);
            $this->validateExclusiveMedia($validator);
            $this->validateYouTubeThumbnailExclusive($validator);
            $this->validateYouTubeMadeForKids($validator, $this->input('channel_ids', []));
        });
    }

    protected function validateInstagramRequiresMedia(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        $channelIds = $this->input('channel_ids', []);
        if (empty($channelIds)) {
            return;
        }

        $hasInstagramChannel = SocialAccount::whereIn('id', $channelIds)
            ->where('platform', SocialAccount::PLATFORM_INSTAGRAM_BUSINESS)
            ->exists();

        $hasImage = $this->hasFile('image') || filled($this->input('image_url'));
        $hasVideo = $this->hasFile('video') || filled($this->input('video_url'));

        if ($hasInstagramChannel && ! $hasImage && ! $hasVideo) {
            $validator->errors()->add(
                'image',
                __('Instagram posts require an image or video.')
            );
        }
    }

    protected function validateContentLengthPerPlatform(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        $channelIds = $this->input('channel_ids', []);
        $content = $this->input('content', '');
        $contentLength = mb_strlen($content);

        if (empty($channelIds)) {
            return;
        }

        $platforms = SocialAccount::whereIn('id', $channelIds)
            ->pluck('platform')
            ->unique();

        foreach ($platforms as $platform) {
            if ($platform === SocialAccount::PLATFORM_INSTAGRAM_BUSINESS && $contentLength > 2200) {
                $validator->errors()->add(
                    'content',
                    __('Instagram captions cannot exceed 2,200 characters.')
                );
                break;
            }
        }
    }

    protected function validateYouTubeApiFields(Validator $validator): void
    {
        $channelIds = $this->input('channel_ids', []);
        $hasVideo = $this->hasFile('video') || filled($this->input('video_url'));

        $this->validateYouTubeRequiresVideo($validator, $channelIds, $hasVideo, 'video');
        $this->validateYouTubeTitle($validator, $channelIds);
        $this->validateYouTubePrivacy($validator, $channelIds);
    }

    protected function validateExclusiveMedia(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        if ($this->hasFile('image') && filled($this->input('image_url'))) {
            $validator->errors()->add(
                'image',
                __('Provide either image or image_url, not both.')
            );
        }

        if ($this->hasFile('video') && filled($this->input('video_url'))) {
            $validator->errors()->add(
                'video',
                __('Provide either video or video_url, not both.')
            );
        }
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Validation failed.',
            'errors' => $validator->errors(),
        ], 422));
    }
}
