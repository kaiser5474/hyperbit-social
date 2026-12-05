<?php

namespace App\Http\Requests;

use App\Models\SocialAccount;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class StoreApiPostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'content' => ['required', 'string', 'max:63206'],
            'channel_ids' => ['required', 'array', 'min:1'],
            'channel_ids.*' => ['required', 'integer'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,gif', 'max:10240'],
            'image_url' => ['nullable', 'url', 'max:2048'],
            'scheduled_at' => ['nullable', 'date'],
        ];
    }

    protected function prepareForValidation(): void
    {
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
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $this->validateInstagramRequiresImage($validator);
            $this->validateContentLengthPerPlatform($validator);
        });
    }

    protected function validateInstagramRequiresImage(Validator $validator): void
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

        if ($hasInstagramChannel && ! $hasImage) {
            $validator->errors()->add(
                'image',
                __('Instagram posts require an image.')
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

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Validation failed.',
            'errors' => $validator->errors(),
        ], 422));
    }
}
