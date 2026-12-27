<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreApiPostRequest;
use App\Http\Requests\UpdateApiPostRequest;
use App\Http\Resources\PostResource;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Services\Publishers\PublisherManager;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PostController extends Controller
{
    protected const MAX_IMAGE_SIZE = 10 * 1024 * 1024; // 10MB

    protected const MAX_VIDEO_SIZE = 100 * 1024 * 1024; // 100MB (shared hosting)

    protected const MAX_THUMBNAIL_SIZE = 2 * 1024 * 1024; // 2MB (YouTube custom thumbnails)

    protected const ALLOWED_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/gif',
    ];

    protected const ALLOWED_THUMBNAIL_MIME_TYPES = [
        'image/jpeg',
        'image/png',
    ];

    protected const ALLOWED_VIDEO_MIME_TYPES = [
        'video/mp4',
        'video/quicktime',
        'video/x-msvideo',
        'video/webm',
        'video/x-matroska',
    ];

    public function __construct(
        protected PublisherManager $publisherManager
    ) {}

    public function store(StoreApiPostRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $mediaPath = null;
        $mediaType = null;
        $mediaUrl = null;

        if ($request->hasFile('image')) {
            $file = $request->file('image');
            $mediaPath = $file->store('posts', 'public');
            $mediaType = $file->getMimeType();
            $mediaUrl = url('storage/'.$mediaPath);
        } elseif (filled($validated['image_url'] ?? null)) {
            $downloadResult = $this->downloadImage($validated['image_url']);

            if ($downloadResult['error'] ?? false) {
                return response()->json([
                    'message' => 'Image download failed.',
                    'errors' => ['image_url' => [$downloadResult['error']]],
                ], 422);
            }

            $mediaPath = $downloadResult['path'];
            $mediaType = $downloadResult['mime_type'];
            $mediaUrl = url('storage/'.$mediaPath);
        }

        $videoPath = null;
        $videoType = null;
        $videoUrl = null;

        if ($request->hasFile('video')) {
            $file = $request->file('video');
            $videoPath = $file->store('posts/videos', 'public');
            $videoType = $file->getMimeType();
            $videoUrl = url('storage/'.$videoPath);
        } elseif (filled($validated['video_url'] ?? null)) {
            $downloadResult = $this->downloadVideo($validated['video_url']);

            if ($downloadResult['error'] ?? false) {
                return response()->json([
                    'message' => 'Video download failed.',
                    'errors' => ['video_url' => [$downloadResult['error']]],
                ], 422);
            }

            $videoPath = $downloadResult['path'];
            $videoType = $downloadResult['mime_type'];
            $videoUrl = url('storage/'.$videoPath);
        }

        $thumbnailPath = null;
        $thumbnailUrl = null;

        if ($request->hasFile('thumbnail')) {
            $file = $request->file('thumbnail');
            $thumbnailPath = $file->store('posts/thumbnails', 'public');
            $thumbnailUrl = url('storage/'.$thumbnailPath);
        } elseif (filled($validated['thumbnail_url'] ?? null)) {
            $downloadResult = $this->downloadThumbnail($validated['thumbnail_url']);

            if ($downloadResult['error'] ?? false) {
                return response()->json([
                    'message' => 'Thumbnail download failed.',
                    'errors' => ['thumbnail_url' => [$downloadResult['error']]],
                ], 422);
            }

            $thumbnailPath = $downloadResult['path'];
            $thumbnailUrl = url('storage/'.$thumbnailPath);
        }

        $includesYouTube = SocialAccount::whereIn('id', $validated['channel_ids'])
            ->where('platform', SocialAccount::PLATFORM_YOUTUBE)
            ->exists();

        $scheduledAt = null;
        $status = Post::STATUS_PUBLISHING;

        if (filled($validated['scheduled_at'] ?? null)) {
            $scheduledAt = Carbon::parse($validated['scheduled_at'])->utc();

            if ($scheduledAt->isPast()) {
                return response()->json([
                    'message' => 'Validation failed.',
                    'errors' => ['scheduled_at' => [__('Scheduled time must be in the future.')]],
                ], 422);
            }

            $status = Post::STATUS_SCHEDULED;
        } elseif ($includesYouTube) {
            // Defer YouTube uploads to the scheduler (shared hosting timeouts).
            $scheduledAt = now();
            $status = Post::STATUS_SCHEDULED;
        }

        $post = $user->posts()->create([
            'content' => $validated['content'],
            'first_comment' => $validated['first_comment'] ?? null,
            'is_ai_generated' => $request->boolean('is_ai_generated'),
            'media_path' => $mediaPath,
            'media_type' => $mediaType,
            'media_url' => $mediaUrl,
            'video_path' => $videoPath,
            'video_type' => $videoType,
            'video_url' => $videoUrl,
            'youtube_title' => $validated['youtube_title'] ?? null,
            'youtube_privacy' => $validated['youtube_privacy'] ?? 'public',
            'youtube_tags' => $validated['youtube_tags'] ?? [],
            'youtube_made_for_kids' => $request->parsedYouTubeMadeForKids(),
            'youtube_thumbnail_path' => $thumbnailPath,
            'youtube_thumbnail_url' => $thumbnailUrl,
            'scheduled_at' => $scheduledAt,
            'timezone' => $user->timezone ?? 'UTC',
            'status' => $status,
        ]);

        foreach ($validated['channel_ids'] as $channelId) {
            $post->channels()->attach($channelId, ['status' => 'pending']);
        }

        if ($status === Post::STATUS_PUBLISHING) {
            $this->publishPost($post);
        }

        $post->load('postChannels.socialAccount');

        $message = match (true) {
            $status === Post::STATUS_SCHEDULED && $includesYouTube && ! filled($validated['scheduled_at'] ?? null) => __('Post queued for publishing. YouTube uploads run via the scheduler.'),
            $status === Post::STATUS_SCHEDULED => __('Post scheduled successfully.'),
            default => __('Post created and publishing.'),
        };

        return response()->json([
            'message' => $message,
            'data' => new PostResource($post),
        ], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $post = Post::where('user_id', $request->user()->id)
            ->with('postChannels.socialAccount')
            ->find($id);

        if (! $post) {
            return response()->json([
                'message' => 'Post not found.',
            ], 404);
        }

        return response()->json([
            'data' => new PostResource($post),
        ]);
    }

    public function update(UpdateApiPostRequest $request, int $id): JsonResponse
    {
        $post = Post::where('user_id', $request->user()->id)
            ->with('postChannels.socialAccount')
            ->find($id);

        if (! $post) {
            return response()->json([
                'message' => 'Post not found.',
            ], 404);
        }

        if (! $post->canBeEdited()) {
            return response()->json([
                'message' => __('This post cannot be edited.'),
            ], 422);
        }

        $validated = $request->validated();

        $thumbnailPath = $post->youtube_thumbnail_path;
        $thumbnailUrl = $post->youtube_thumbnail_url;

        if ($request->hasFile('thumbnail')) {
            if ($post->youtube_thumbnail_path) {
                Storage::disk('public')->delete($post->youtube_thumbnail_path);
            }

            $file = $request->file('thumbnail');
            $thumbnailPath = $file->store('posts/thumbnails', 'public');
            $thumbnailUrl = url('storage/'.$thumbnailPath);
        } elseif (filled($validated['thumbnail_url'] ?? null)) {
            $downloadResult = $this->downloadThumbnail($validated['thumbnail_url']);

            if ($downloadResult['error'] ?? false) {
                return response()->json([
                    'message' => 'Thumbnail download failed.',
                    'errors' => ['thumbnail_url' => [$downloadResult['error']]],
                ], 422);
            }

            if ($post->youtube_thumbnail_path) {
                Storage::disk('public')->delete($post->youtube_thumbnail_path);
            }

            $thumbnailPath = $downloadResult['path'];
            $thumbnailUrl = url('storage/'.$thumbnailPath);
        } elseif ($request->boolean('remove_thumbnail') && $post->youtube_thumbnail_path) {
            Storage::disk('public')->delete($post->youtube_thumbnail_path);
            $thumbnailPath = null;
            $thumbnailUrl = null;
        }

        $videoPath = $post->video_path;
        $videoType = $post->video_type;
        $videoUrl = $post->video_url;

        if ($request->hasFile('video')) {
            if ($post->video_path) {
                Storage::disk('public')->delete($post->video_path);
            }

            $file = $request->file('video');
            $videoPath = $file->store('posts/videos', 'public');
            $videoType = $file->getMimeType();
            $videoUrl = url('storage/'.$videoPath);
        } elseif (filled($validated['video_url'] ?? null)) {
            $downloadResult = $this->downloadVideo($validated['video_url']);

            if ($downloadResult['error'] ?? false) {
                return response()->json([
                    'message' => 'Video download failed.',
                    'errors' => ['video_url' => [$downloadResult['error']]],
                ], 422);
            }

            if ($post->video_path) {
                Storage::disk('public')->delete($post->video_path);
            }

            $videoPath = $downloadResult['path'];
            $videoType = $downloadResult['mime_type'];
            $videoUrl = url('storage/'.$videoPath);
        }

        $scheduledAt = $post->scheduled_at;
        $status = $post->status;

        if (array_key_exists('scheduled_at', $validated) && filled($validated['scheduled_at'])) {
            $scheduledAt = Carbon::parse($validated['scheduled_at'])->utc();

            if ($scheduledAt->isPast()) {
                return response()->json([
                    'message' => 'Validation failed.',
                    'errors' => ['scheduled_at' => [__('Scheduled time must be in the future.')]],
                ], 422);
            }

            $status = Post::STATUS_SCHEDULED;
        }

        $channelIds = $validated['channel_ids'] ?? $post->channels->pluck('id')->all();

        $post->update([
            'content' => $validated['content'] ?? $post->content,
            'first_comment' => array_key_exists('first_comment', $validated)
                ? $validated['first_comment']
                : $post->first_comment,
            'is_ai_generated' => $request->filled('is_ai_generated')
                ? $request->boolean('is_ai_generated')
                : $post->is_ai_generated,
            'video_path' => $videoPath,
            'video_type' => $videoType,
            'video_url' => $videoUrl,
            'youtube_title' => array_key_exists('youtube_title', $validated)
                ? $validated['youtube_title']
                : $post->youtube_title,
            'youtube_privacy' => $validated['youtube_privacy'] ?? $post->youtube_privacy ?? 'public',
            'youtube_tags' => array_key_exists('youtube_tags', $validated)
                ? ($validated['youtube_tags'] ?? [])
                : ($post->youtube_tags ?? []),
            'youtube_made_for_kids' => $request->has('youtube_made_for_kids')
                ? $request->parsedYouTubeMadeForKids()
                : $post->getYouTubeMadeForKidsOverride(),
            'youtube_thumbnail_path' => $thumbnailPath,
            'youtube_thumbnail_url' => $thumbnailUrl,
            'scheduled_at' => $scheduledAt,
            'status' => $status,
        ]);

        if (isset($validated['channel_ids'])) {
            $post->channels()->sync(
                collect($channelIds)->mapWithKeys(fn ($id) => [$id => ['status' => 'pending']])->all()
            );
        }

        $post->load('postChannels.socialAccount');

        return response()->json([
            'message' => __('Post updated successfully.'),
            'data' => new PostResource($post),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $post = Post::where('user_id', $request->user()->id)->find($id);

        if (! $post) {
            return response()->json([
                'message' => 'Post not found.',
            ], 404);
        }

        if (! $post->canBeCancelled()) {
            return response()->json([
                'message' => __('Only scheduled posts can be cancelled.'),
            ], 422);
        }

        $post->cancel();

        if ($post->media_path) {
            Storage::disk('public')->delete($post->media_path);
        }

        if ($post->video_path) {
            Storage::disk('public')->delete($post->video_path);
        }

        if ($post->youtube_thumbnail_path) {
            Storage::disk('public')->delete($post->youtube_thumbnail_path);
        }

        return response()->json([
            'message' => __('Post cancelled successfully.'),
        ]);
    }

    protected function downloadImage(string $url): array
    {
        try {
            $response = Http::timeout(30)
                ->withOptions(['stream' => true])
                ->get($url);

            if (! $response->successful()) {
                return ['error' => __('Could not download image: HTTP :status', ['status' => $response->status()])];
            }

            $contentType = $response->header('Content-Type');
            $mimeType = explode(';', $contentType)[0] ?? '';

            if (! in_array($mimeType, self::ALLOWED_MIME_TYPES, true)) {
                return ['error' => __('Invalid image type. Allowed: JPG, PNG, GIF.')];
            }

            $body = $response->body();
            $size = strlen($body);

            if ($size > self::MAX_IMAGE_SIZE) {
                return ['error' => __('Image exceeds 10MB limit.')];
            }

            $extension = match ($mimeType) {
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/gif' => 'gif',
                default => 'jpg',
            };

            $filename = 'posts/'.Str::uuid().'.'.$extension;
            Storage::disk('public')->put($filename, $body);

            return [
                'path' => $filename,
                'mime_type' => $mimeType,
            ];

        } catch (\Exception $e) {
            Log::error('Image download failed', [
                'url' => $url,
                'error' => $e->getMessage(),
            ]);

            return ['error' => __('Could not download image.')];
        }
    }

    protected function downloadVideo(string $url): array
    {
        try {
            $response = Http::timeout(120)
                ->withOptions(['stream' => true])
                ->get($url);

            if (! $response->successful()) {
                return ['error' => __('Could not download video: HTTP :status', ['status' => $response->status()])];
            }

            $contentType = $response->header('Content-Type');
            $mimeType = explode(';', (string) $contentType)[0] ?? '';

            if (! in_array($mimeType, self::ALLOWED_VIDEO_MIME_TYPES, true)) {
                return ['error' => __('Invalid video type. Allowed: MP4, MOV, AVI, WebM, MKV.')];
            }

            $body = $response->body();
            $size = strlen($body);

            if ($size > self::MAX_VIDEO_SIZE) {
                return ['error' => __('Video exceeds 100MB limit.')];
            }

            $extension = match ($mimeType) {
                'video/mp4' => 'mp4',
                'video/quicktime' => 'mov',
                'video/x-msvideo' => 'avi',
                'video/webm' => 'webm',
                'video/x-matroska' => 'mkv',
                default => 'mp4',
            };

            $filename = 'posts/videos/'.Str::uuid().'.'.$extension;
            Storage::disk('public')->put($filename, $body);

            return [
                'path' => $filename,
                'mime_type' => $mimeType,
            ];

        } catch (\Exception $e) {
            Log::error('Video download failed', [
                'url' => $url,
                'error' => $e->getMessage(),
            ]);

            return ['error' => __('Could not download video.')];
        }
    }

    protected function downloadThumbnail(string $url): array
    {
        try {
            $response = Http::timeout(30)
                ->withOptions(['stream' => true])
                ->get($url);

            if (! $response->successful()) {
                return ['error' => __('Could not download thumbnail: HTTP :status', ['status' => $response->status()])];
            }

            $contentType = $response->header('Content-Type');
            $mimeType = explode(';', (string) $contentType)[0] ?? '';

            if (! in_array($mimeType, self::ALLOWED_THUMBNAIL_MIME_TYPES, true)) {
                return ['error' => __('Invalid thumbnail type. Allowed: JPG, PNG.')];
            }

            $body = $response->body();
            $size = strlen($body);

            if ($size > self::MAX_THUMBNAIL_SIZE) {
                return ['error' => __('Thumbnail exceeds 2MB limit.')];
            }

            $extension = $mimeType === 'image/png' ? 'png' : 'jpg';
            $filename = 'posts/thumbnails/'.Str::uuid().'.'.$extension;
            Storage::disk('public')->put($filename, $body);

            return [
                'path' => $filename,
                'mime_type' => $mimeType,
            ];

        } catch (\Exception $e) {
            Log::error('Thumbnail download failed', [
                'url' => $url,
                'error' => $e->getMessage(),
            ]);

            return ['error' => __('Could not download thumbnail.')];
        }
    }

    protected function publishPost(Post $post): void
    {
        $post->load('postChannels.socialAccount');

        if ($post->postChannels->isEmpty()) {
            Log::warning('Refusing to publish a post with no channels', [
                'post_id' => $post->id,
            ]);
            $post->markAsFailed();

            return;
        }

        $allSuccessful = true;

        foreach ($post->postChannels as $postChannel) {
            $result = $this->publisherManager->publish($postChannel);

            if ($result->success) {
                $postChannel->markAsPublished(
                    $result->platformPostId,
                    $result->permalink,
                    $result->warningMessage,
                    $result->firstCommentId,
                    $result->firstCommentError
                );
            } elseif ($result->needsPolling) {
                $postChannel->setContainer($result->containerId, $result->containerStatus);
                $allSuccessful = false;
            } else {
                $postChannel->markAsFailed($result->errorMessage, $result->errorCode);
                $allSuccessful = false;
            }
        }

        if ($allSuccessful) {
            $post->markAsPublished();
        } else {
            $pendingCount = $post->postChannels()->where('status', 'pending')->count();
            $publishingCount = $post->postChannels()->where('status', 'publishing')->count();
            $failedCount = $post->postChannels()->where('status', 'failed')->count();

            if ($pendingCount === 0 && $publishingCount === 0) {
                if ($failedCount === $post->postChannels()->count()) {
                    $post->markAsFailed();
                } else {
                    $post->markAsPublished();
                }
            }
        }

        Log::info('API post publish attempt completed', [
            'post_id' => $post->id,
            'status' => $post->fresh()->status,
        ]);
    }
}
