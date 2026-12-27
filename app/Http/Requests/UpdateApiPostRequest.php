<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizesAiLabel;
use App\Http\Requests\Concerns\ValidatesYouTubeVideo;
use App\Models\Post;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class UpdateApiPostRequest extends FormRequest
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
            'content' => ['sometimes', 'required', 'string', 'max:63206'],
            'first_comment' => ['nullable', 'string', 'max:8000'],
            'is_ai_generated' => ['nullable', 'boolean'],
            'channel_ids' => ['sometimes', 'required', 'array', 'min:1'],
            'channel_ids.*' => ['required', 'integer'],
            'video' => ['nullable', 'file', 'mimetypes:video/mp4,video/quicktime,video/x-msvideo,video/webm,video/x-matroska', 'max:102400'],
            'video_url' => ['nullable', 'url', 'max:2048'],
            'youtube_title' => ['nullable', 'string', 'max:100'],
            'youtube_privacy' => ['nullable', 'in:public,unlisted,private'],
            'youtube_tags' => ['nullable'],
            'youtube_made_for_kids' => ['nullable', 'boolean'],
            'thumbnail' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:2048'],
            'thumbnail_url' => ['nullable', 'url', 'max:2048'],
            'remove_thumbnail' => ['nullable', 'boolean'],
            'scheduled_at' => ['nullable', 'date'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeAiLabel();

        if ($this->has('channel_ids')) {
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

        if ($this->has('youtube_privacy') && ! $this->filled('youtube_privacy')) {
            $this->merge(['youtube_privacy' => 'public']);
        }

        if ($this->has('first_comment') && ! is_string($this->input('first_comment'))) {
            $this->merge(['first_comment' => null]);
        } elseif ($this->has('first_comment')) {
            $trimmed = trim((string) $this->input('first_comment'));
            $this->merge(['first_comment' => $trimmed === '' ? null : $trimmed]);
        }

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
            $this->validateYouTubeApiFields($validator);
            $this->validateYouTubeThumbnailExclusive($validator);
            $this->validateYouTubeMadeForKids($validator, $this->resolvedChannelIds());
        });
    }

    protected function validateYouTubeApiFields(Validator $validator): void
    {
        $channelIds = $this->resolvedChannelIds();
        /** @var Post|null $post */
        $post = Post::where('user_id', $this->user()->id)->find($this->route('id'));

        $existingVideo = $post?->video_path;
        $uploadingNew = $this->hasFile('video') || filled($this->input('video_url'));
        $willHaveVideo = (bool) $existingVideo || $uploadingNew;

        $this->validateYouTubeRequiresVideo($validator, $channelIds, $willHaveVideo, 'video');
        $this->validateYouTubeTitle($validator, $channelIds);
        $this->validateYouTubePrivacy($validator, $channelIds);

        if ($this->hasFile('video') && filled($this->input('video_url'))) {
            $validator->errors()->add(
                'video',
                __('Provide either video or video_url, not both.')
            );
        }
    }

    /**
     * @return array<int, int>
     */
    protected function resolvedChannelIds(): array
    {
        if ($this->has('channel_ids')) {
            return $this->input('channel_ids', []);
        }

        /** @var Post|null $post */
        $post = Post::where('user_id', $this->user()->id)->find($this->route('id'));

        return $post?->channels()->pluck('social_accounts.id')->map(fn ($id) => (int) $id)->all() ?? [];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Validation failed.',
            'errors' => $validator->errors(),
        ], 422));
    }
}
