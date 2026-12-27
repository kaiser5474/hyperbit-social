<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizesAiLabel;
use App\Http\Requests\Concerns\NormalizesPostChannels;
use App\Http\Requests\Concerns\ValidatesYouTubeVideo;
use App\Models\SocialAccount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdatePostRequest extends FormRequest
{
    use NormalizesAiLabel;
    use NormalizesPostChannels;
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
            'media' => ['nullable', 'file', 'mimes:jpg,jpeg,png,gif', 'max:10240'],
            'remove_media' => ['nullable', 'boolean'],
            'video' => ['nullable', 'file', 'mimetypes:video/mp4,video/quicktime,video/x-msvideo,video/webm,video/x-matroska', 'max:102400'],
            'remove_video' => ['nullable', 'boolean'],
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => ['required', 'integer', 'exists:social_accounts,id'],
            'scheduled_at' => ['nullable', 'date', 'after:now'],
            'timezone' => ['nullable', 'string', 'timezone'],
            'youtube_title' => ['nullable', 'string', 'max:100'],
            'youtube_privacy' => ['nullable', 'in:public,unlisted,private'],
            'youtube_tags' => ['nullable', 'string', 'max:500'],
            'youtube_made_for_kids' => ['nullable', 'in:0,1'],
            'thumbnail' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:2048'],
            'remove_thumbnail' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'content.required' => __('Please enter your post content.'),
            'content.max' => __('Post content is too long.'),
            'media.mimes' => __('Please upload a valid image (JPG, PNG, or GIF).'),
            'media.max' => __('Image must be less than 10MB.'),
            'video.mimetypes' => __('Please upload a valid video (MP4, MOV, AVI, WebM, or MKV).'),
            'video.max' => __('Video must be less than 100MB (shared hosting upload limit).'),
            'thumbnail.mimes' => __('YouTube thumbnail must be a JPG or PNG image.'),
            'thumbnail.max' => __('YouTube thumbnail must be 2MB or smaller.'),
            'channels.required' => __('Please select at least one channel.'),
            'channels.min' => __('Please select at least one channel.'),
            'scheduled_at.after' => __('Scheduled time must be in the future.'),
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeAiLabel();

        $this->normalizeChannels();

        if (! $this->filled('youtube_privacy')) {
            $this->merge(['youtube_privacy' => 'public']);
        }

        if ($this->has('first_comment')) {
            $trimmed = trim((string) $this->input('first_comment'));
            $this->merge(['first_comment' => $trimmed === '' ? null : $trimmed]);
        }
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $this->validateInstagramRequiresMedia($validator);
                $this->validateYouTubeFields($validator);
                $this->validateYouTubeMadeForKids($validator, $this->input('channels', []));
            },
        ];
    }

    protected function validateInstagramRequiresMedia(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        $channelIds = $this->input('channels', []);
        if (empty($channelIds)) {
            return;
        }

        $hasInstagramChannel = SocialAccount::whereIn('id', $channelIds)
            ->where('platform', SocialAccount::PLATFORM_INSTAGRAM_BUSINESS)
            ->exists();

        if (! $hasInstagramChannel) {
            return;
        }

        $post = $this->route('post');

        $existingMedia = $post?->media_path;
        $removingMedia = $this->boolean('remove_media');
        $uploadingNewImage = $this->hasFile('media');
        $willHaveImage = ($existingMedia && ! $removingMedia) || $uploadingNewImage;

        $existingVideo = $post?->video_path;
        $removingVideo = $this->boolean('remove_video');
        $uploadingNewVideo = $this->hasFile('video');
        $willHaveVideo = ($existingVideo && ! $removingVideo) || $uploadingNewVideo;

        if (! $willHaveImage && ! $willHaveVideo) {
            $validator->errors()->add(
                'media',
                __('Instagram posts require an image or video. Please upload media or deselect the Instagram channel.')
            );
        }
    }

    protected function validateYouTubeFields(Validator $validator): void
    {
        $channelIds = $this->input('channels', []);
        $post = $this->route('post');
        $existingVideo = $post?->video_path;
        $removingVideo = $this->boolean('remove_video');
        $uploadingNew = $this->hasFile('video');
        $willHaveVideo = ($existingVideo && ! $removingVideo) || $uploadingNew;

        $this->validateYouTubeRequiresVideo($validator, $channelIds, (bool) $willHaveVideo, 'video');
        $this->validateYouTubeTitle($validator, $channelIds);
        $this->validateYouTubePrivacy($validator, $channelIds);
    }

    /**
     * @return array<int, string>
     */
    public function parsedYouTubeTags(): array
    {
        $raw = $this->input('youtube_tags', '');

        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }

        return collect(explode(',', $raw))
            ->map(fn ($tag) => trim($tag))
            ->filter()
            ->unique()
            ->take(15)
            ->values()
            ->all();
    }
}
