<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePostRequest;
use App\Http\Requests\UpdatePostRequest;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Services\Insights\InsightsFetcher;
use App\Services\Publishers\PublisherManager;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class PostController extends Controller
{
    public function __construct(
        protected PublisherManager $publisherManager,
        protected InsightsFetcher $insightsFetcher
    ) {}

    public function index(Request $request): View
    {
        $user = auth()->user();

        $filters = [
            'status' => $request->string('status')->toString(),
            'account' => $request->integer('account') ?: null,
            'platform' => $request->string('platform')->toString(),
            'media' => $request->string('media')->toString(),
            'from' => $request->string('from')->toString(),
            'to' => $request->string('to')->toString(),
            'q' => trim($request->string('q')->toString()),
            'sort' => $request->string('sort')->toString() === 'oldest' ? 'oldest' : 'newest',
        ];

        $query = $user->posts()->withCount('channels')->with('channels');

        if ($filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        $account = $filters['account'] ? $user->socialAccounts()->find($filters['account']) : null;

        if ($account) {
            $query->whereHas('channels', fn ($q) => $q->whereKey($account->id));
        }

        $platforms = [
            SocialAccount::PLATFORM_FACEBOOK_PAGE,
            SocialAccount::PLATFORM_INSTAGRAM_BUSINESS,
            SocialAccount::PLATFORM_YOUTUBE,
            SocialAccount::PLATFORM_THREADS,
        ];

        if (in_array($filters['platform'], $platforms, true)) {
            $query->whereHas('channels', fn ($q) => $q->where('platform', $filters['platform']));
        }

        match ($filters['media']) {
            'video' => $query->whereNotNull('video_path')->where('video_path', '!=', ''),
            'image' => $query->whereNotNull('media_path')->where('media_path', '!=', ''),
            'text' => $query->where(fn ($q) => $q->whereNull('media_path')->orWhere('media_path', ''))
                ->where(fn ($q) => $q->whereNull('video_path')->orWhere('video_path', '')),
            default => null,
        };

        if ($filters['q'] !== '') {
            $query->where('content', 'like', '%'.addcslashes($filters['q'], '%_\\').'%');
        }

        // Filter and sort on the date the post shows: published, else scheduled, else created.
        $dateExpression = 'COALESCE(published_at, scheduled_at, created_at)';
        $timezone = $user->timezone ?: config('app.timezone');

        foreach (['from' => 'startOfDay', 'to' => 'endOfDay'] as $key => $edge) {
            if ($filters[$key] === '') {
                continue;
            }

            try {
                $date = Carbon::createFromFormat('Y-m-d', $filters[$key], $timezone)->{$edge}()->utc();
                $query->whereRaw($dateExpression.($key === 'from' ? ' >= ?' : ' <= ?'), [$date->toDateTimeString()]);
            } catch (\Throwable) {
                $filters[$key] = '';
            }
        }

        $posts = $query
            ->orderByRaw($dateExpression.($filters['sort'] === 'oldest' ? ' asc' : ' desc'))
            ->orderBy('id', $filters['sort'] === 'oldest' ? 'asc' : 'desc')
            ->paginate(20)
            ->withQueryString();

        $accounts = $user->socialAccounts()->orderBy('platform_name')->get(['id', 'platform', 'platform_name']);

        $view = $request->header('X-Posts-Panel') === '1'
            ? 'posts.partials.panel'
            : 'posts.index';

        return view($view, compact('posts', 'account', 'accounts', 'filters', 'timezone'));
    }

    public function create(): View
    {
        $accounts = auth()->user()->activeSocialAccounts()->get();

        if ($accounts->isEmpty()) {
            return view('posts.no-accounts');
        }

        return view('posts.create', compact('accounts'));
    }

    public function store(StorePostRequest $request): RedirectResponse
    {
        $user = auth()->user();
        $data = $request->validated();

        $mediaPath = null;
        $mediaType = null;
        $mediaUrl = null;

        if ($request->hasFile('media')) {
            $file = $request->file('media');
            $mediaPath = $file->store('posts', 'public');
            $mediaType = $file->getMimeType();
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
        }

        $thumbnailPath = null;
        $thumbnailUrl = null;

        if ($request->hasFile('thumbnail')) {
            $file = $request->file('thumbnail');
            $thumbnailPath = $file->store('posts/thumbnails', 'public');
            $thumbnailUrl = url('storage/'.$thumbnailPath);
        }

        $includesYouTube = SocialAccount::whereIn('id', $data['channels'])
            ->where('platform', SocialAccount::PLATFORM_YOUTUBE)
            ->exists();

        $scheduledAt = null;
        $status = Post::STATUS_DRAFT;

        if ($data['action'] === 'schedule' && ! empty($data['scheduled_at'])) {
            $timezone = $data['timezone'] ?? $user->timezone;
            $scheduledAt = Carbon::parse($data['scheduled_at'], $timezone)->utc();
            $status = Post::STATUS_SCHEDULED;
        } elseif ($data['action'] === 'publish_now') {
            // YouTube video uploads must run via cron (shared hosting timeouts).
            if ($includesYouTube) {
                $scheduledAt = now();
                $status = Post::STATUS_SCHEDULED;
            } else {
                $status = Post::STATUS_PUBLISHING;
            }
        }

        $post = $user->posts()->create([
            'content' => $data['content'],
            'first_comment' => $data['first_comment'] ?? null,
            'is_ai_generated' => $request->boolean('is_ai_generated'),
            'media_path' => $mediaPath,
            'media_type' => $mediaType,
            'media_url' => $mediaUrl,
            'video_path' => $videoPath,
            'video_type' => $videoType,
            'video_url' => $videoUrl,
            'youtube_title' => $data['youtube_title'] ?? null,
            'youtube_privacy' => $data['youtube_privacy'] ?? 'public',
            'youtube_tags' => $request->parsedYouTubeTags(),
            'youtube_made_for_kids' => $request->parsedYouTubeMadeForKids(),
            'youtube_thumbnail_path' => $thumbnailPath,
            'youtube_thumbnail_url' => $thumbnailUrl,
            'scheduled_at' => $scheduledAt,
            'timezone' => $data['timezone'] ?? $user->timezone,
            'status' => $status,
        ]);

        foreach ($data['channels'] as $channelId) {
            $post->channels()->attach($channelId, ['status' => 'pending']);
        }

        if ($data['action'] === 'publish_now' && ! $includesYouTube) {
            try {
                $this->publishPost($post);
            } catch (\Throwable $e) {
                Log::error('Publish now failed unexpectedly', [
                    'post_id' => $post->id,
                    'error' => $e->getMessage(),
                ]);
                $post->refresh();
                if (! $post->isPublished() && ! $post->isFailed()) {
                    $post->markAsFailed();
                }

                return redirect()->route('posts.show', $post)
                    ->with('error', __('Publishing failed. Check the channel status below.'));
            }

            return $this->redirectAfterPublish($post);
        }

        if ($data['action'] === 'publish_now' && $includesYouTube) {
            return redirect()->route('posts.show', $post)
                ->with('success', __('Your post is queued for publishing. YouTube uploads run via the scheduler to respect shared hosting limits.'));
        }

        return redirect()->route('posts.index')
            ->with('success', __('Post scheduled successfully.'));
    }

    public function show(Post $post): View
    {
        $this->authorize('view', $post);

        $post->load('channels', 'postChannels.socialAccount');

        // Do not fetch insights here — that was blocking the page after publish.
        // Users refresh metrics explicitly via posts.insights.refresh.

        return view('posts.show', compact('post'));
    }

    public function refreshInsights(Post $post): RedirectResponse
    {
        $this->authorize('view', $post);

        $post->load('postChannels.socialAccount');

        $hasPublishedChannels = $post->postChannels->contains(
            fn ($channel) => $channel->isPublished() && filled($channel->platform_post_id)
        );

        if (! $hasPublishedChannels) {
            return redirect()->route('posts.show', $post)
                ->with('error', __('Metrics are available after the post is published.'));
        }

        try {
            $this->insightsFetcher->refreshPost($post, force: true);
        } catch (\Throwable $e) {
            Log::error('Insights refresh failed unexpectedly', [
                'post_id' => $post->id,
                'error' => $e->getMessage(),
            ]);

            return redirect()->route('posts.show', $post)
                ->with('error', __('Could not load metrics. Please try again.'));
        }

        return redirect()->route('posts.show', $post)
            ->with('success', __('Metrics updated.'));
    }

    public function edit(Post $post): View|RedirectResponse
    {
        $this->authorize('update', $post);

        if (! $post->canBeEdited()) {
            return redirect()->route('posts.show', $post)
                ->with('error', __('This post cannot be edited.'));
        }

        $accounts = auth()->user()->activeSocialAccounts()->get();
        $selectedChannels = $post->channels->pluck('id')->toArray();

        return view('posts.edit', compact('post', 'accounts', 'selectedChannels'));
    }

    public function update(UpdatePostRequest $request, Post $post): RedirectResponse
    {
        $this->authorize('update', $post);

        if (! $post->canBeEdited()) {
            return redirect()->route('posts.show', $post)
                ->with('error', __('This post cannot be edited.'));
        }

        $data = $request->validated();
        $user = auth()->user();

        $mediaPath = $post->media_path;
        $mediaType = $post->media_type;
        $mediaUrl = $post->media_url;

        if ($request->hasFile('media')) {
            if ($post->media_path) {
                Storage::disk('public')->delete($post->media_path);
            }

            $file = $request->file('media');
            $mediaPath = $file->store('posts', 'public');
            $mediaType = $file->getMimeType();
            $mediaUrl = url('storage/'.$mediaPath);
        } elseif ($request->boolean('remove_media') && $post->media_path) {
            Storage::disk('public')->delete($post->media_path);
            $mediaPath = null;
            $mediaType = null;
            $mediaUrl = null;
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
        } elseif ($request->boolean('remove_video') && $post->video_path) {
            Storage::disk('public')->delete($post->video_path);
            $videoPath = null;
            $videoType = null;
            $videoUrl = null;
        }

        $thumbnailPath = $post->youtube_thumbnail_path;
        $thumbnailUrl = $post->youtube_thumbnail_url;

        if ($request->hasFile('thumbnail')) {
            if ($post->youtube_thumbnail_path) {
                Storage::disk('public')->delete($post->youtube_thumbnail_path);
            }

            $file = $request->file('thumbnail');
            $thumbnailPath = $file->store('posts/thumbnails', 'public');
            $thumbnailUrl = url('storage/'.$thumbnailPath);
        } elseif ($request->boolean('remove_thumbnail') && $post->youtube_thumbnail_path) {
            Storage::disk('public')->delete($post->youtube_thumbnail_path);
            $thumbnailPath = null;
            $thumbnailUrl = null;
        }

        $scheduledAt = $post->scheduled_at;
        $status = $post->status;

        if (! empty($data['scheduled_at'])) {
            $timezone = $data['timezone'] ?? $user->timezone;
            $scheduledAt = Carbon::parse($data['scheduled_at'], $timezone)->utc();
            $status = Post::STATUS_SCHEDULED;
        }

        $post->update([
            'content' => $data['content'],
            'first_comment' => array_key_exists('first_comment', $data)
                ? $data['first_comment']
                : $post->first_comment,
            'is_ai_generated' => $request->filled('is_ai_generated')
                ? $request->boolean('is_ai_generated')
                : $post->is_ai_generated,
            'media_path' => $mediaPath,
            'media_type' => $mediaType,
            'media_url' => $mediaUrl,
            'video_path' => $videoPath,
            'video_type' => $videoType,
            'video_url' => $videoUrl,
            'youtube_title' => $data['youtube_title'] ?? $post->youtube_title,
            'youtube_privacy' => $data['youtube_privacy'] ?? $post->youtube_privacy ?? 'public',
            'youtube_tags' => $request->parsedYouTubeTags(),
            'youtube_made_for_kids' => $request->parsedYouTubeMadeForKids(),
            'youtube_thumbnail_path' => $thumbnailPath,
            'youtube_thumbnail_url' => $thumbnailUrl,
            'scheduled_at' => $scheduledAt,
            'timezone' => $data['timezone'] ?? $user->timezone,
            'status' => $status,
        ]);

        $post->channels()->sync(
            collect($data['channels'])->mapWithKeys(fn ($id) => [$id => ['status' => 'pending']])->all()
        );

        return redirect()->route('posts.show', $post)
            ->with('success', __('Post updated successfully.'));
    }

    public function destroy(Post $post): RedirectResponse
    {
        $this->authorize('delete', $post);

        if ($post->media_path) {
            Storage::disk('public')->delete($post->media_path);
        }

        if ($post->video_path) {
            Storage::disk('public')->delete($post->video_path);
        }

        if ($post->youtube_thumbnail_path) {
            Storage::disk('public')->delete($post->youtube_thumbnail_path);
        }

        $post->delete();

        return redirect()->route('posts.index')
            ->with('success', __('Post deleted successfully.'));
    }

    public function cancel(Post $post): RedirectResponse
    {
        $this->authorize('update', $post);

        if (! $post->canBeCancelled()) {
            return redirect()->route('posts.show', $post)
                ->with('error', __('This post cannot be cancelled.'));
        }

        $post->cancel();

        return redirect()->route('posts.show', $post)
            ->with('success', __('Post has been cancelled.'));
    }

    public function publishNow(Post $post): RedirectResponse
    {
        $this->authorize('update', $post);

        if (! in_array($post->status, [Post::STATUS_DRAFT, Post::STATUS_SCHEDULED, Post::STATUS_FAILED])) {
            return redirect()->route('posts.show', $post)
                ->with('error', __('This post cannot be published.'));
        }

        if ($post->postChannels()->doesntExist()) {
            return redirect()->route('posts.show', $post)
                ->with('error', __('Please select at least one channel.'));
        }

        $includesYouTube = $post->postChannels()
            ->whereHas('socialAccount', fn ($q) => $q->where('platform', SocialAccount::PLATFORM_YOUTUBE))
            ->exists();

        if ($includesYouTube) {
            $post->update([
                'status' => Post::STATUS_SCHEDULED,
                'scheduled_at' => now(),
            ]);

            return redirect()->route('posts.show', $post)
                ->with('success', __('Your post is queued for publishing. YouTube uploads run via the scheduler to respect shared hosting limits.'));
        }

        $post->markAsPublishing();

        try {
            $this->publishPost($post);
        } catch (\Throwable $e) {
            Log::error('Publish now failed unexpectedly', [
                'post_id' => $post->id,
                'error' => $e->getMessage(),
            ]);
            $post->refresh();
            if (! $post->isPublished() && ! $post->isFailed()) {
                $post->markAsFailed();
            }

            return redirect()->route('posts.show', $post)
                ->with('error', __('Publishing failed. Check the channel status below.'));
        }

        return $this->redirectAfterPublish($post);
    }

    public function calendar(): View
    {
        $user = auth()->user();

        $posts = $user->posts()
            ->whereIn('status', [
                Post::STATUS_SCHEDULED,
                Post::STATUS_PUBLISHING,
                Post::STATUS_PUBLISHED,
                Post::STATUS_FAILED,
            ])
            ->with('channels')
            ->get()
            ->map(function (Post $post) {
                $date = $post->isPublished()
                    ? ($post->published_at ?? $post->scheduled_at)
                    : ($post->scheduled_at ?? $post->updated_at);

                return [
                    'id' => $post->id,
                    'title' => \Str::limit(preg_replace('/\s+/', ' ', $post->content), 80),
                    'start' => $date?->toIso8601String(),
                    'url' => route('posts.show', $post),
                    'classNames' => ['hb-event', 'hb-status-'.$post->status],
                    'extendedProps' => [
                        'status' => $post->status,
                        'statusLabel' => $post->getStatusLabel(),
                        'content' => \Str::limit($post->content, 280),
                        'channels' => $post->channels->map(fn ($account) => [
                            'id' => $account->id,
                            'platform' => $account->platform,
                            'name' => $account->platform_name,
                            'status' => $account->pivot->status,
                        ])->values(),
                    ],
                ];
            })
            ->filter(fn (array $event) => $event['start'] !== null)
            ->values();

        // Channels for the filter: every active account, plus inactive ones
        // that still have posts on the calendar.
        $usedAccountIds = $posts->flatMap(fn (array $event) => $event['extendedProps']['channels']->pluck('id'))->unique();

        $accounts = $user->socialAccounts()
            ->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', $usedAccountIds))
            ->orderBy('platform_name')
            ->get(['id', 'platform', 'platform_name']);

        return view('posts.calendar', compact('posts', 'accounts'));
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

        Log::info('Post publish attempt completed', [
            'post_id' => $post->id,
            'status' => $post->fresh()->status,
        ]);
    }

    protected function redirectAfterPublish(Post $post): RedirectResponse
    {
        $post->refresh();
        $post->load('postChannels');

        if ($post->isPublished()) {
            return redirect()->route('posts.show', $post)
                ->with('success', __('Your post has been published.'));
        }

        $failedChannel = $post->postChannels->first(
            fn ($channel) => $channel->isFailed()
        );

        if ($post->isFailed() || $failedChannel) {
            return redirect()->route('posts.show', $post)
                ->with('error', $failedChannel?->error_message ?: __('Publishing failed. Check the channel status below.'));
        }

        return redirect()->route('posts.show', $post)
            ->with('success', __('Your post is being published.'));
    }
}
