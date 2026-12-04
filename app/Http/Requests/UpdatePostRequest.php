<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizesPostChannels;
use App\Models\SocialAccount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdatePostRequest extends FormRequest
{
    use NormalizesPostChannels;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'content' => ['required', 'string', 'max:63206'],
            'media' => ['nullable', 'file', 'mimes:jpg,jpeg,png,gif', 'max:10240'],
            'remove_media' => ['nullable', 'boolean'],
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => ['required', 'integer', 'exists:social_accounts,id'],
            'scheduled_at' => ['nullable', 'date', 'after:now'],
            'timezone' => ['nullable', 'string', 'timezone'],
        ];
    }

    public function messages(): array
    {
        return [
            'content.required' => __('Please enter your post content.'),
            'content.max' => __('Post content is too long.'),
            'media.mimes' => __('Please upload a valid image (JPG, PNG, or GIF).'),
            'media.max' => __('Image must be less than 10MB.'),
            'channels.required' => __('Please select at least one channel.'),
            'channels.min' => __('Please select at least one channel.'),
            'scheduled_at.after' => __('Scheduled time must be in the future.'),
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeChannels();
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $this->validateInstagramRequiresImage($validator);
            },
        ];
    }

    protected function validateInstagramRequiresImage(Validator $validator): void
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
        $uploadingNew = $this->hasFile('media');

        $willHaveMedia = ($existingMedia && ! $removingMedia) || $uploadingNew;

        if (! $willHaveMedia) {
            $validator->errors()->add(
                'media',
                __('Instagram posts require an image. Please upload an image or deselect the Instagram channel.')
            );
        }
    }
}
