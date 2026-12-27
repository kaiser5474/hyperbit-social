<x-layouts.app :title="__('Post Details')">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="mb-8">
            <a href="{{ route('posts.index') }}" class="text-indigo-600 hover:text-indigo-500 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 rounded">
                ← {{ __('Back to Posts') }}
            </a>
            <div class="mt-2 flex items-center justify-between gap-4">
                <h1 class="text-2xl font-bold text-gray-900 text-pretty">{{ __('Post Details') }}</h1>
                <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium {{ $post->getStatusBadgeClass() }}">
                    {{ $post->getStatusLabel() }}
                </span>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 p-6 mb-6">
            <div class="prose max-w-none">
                <p class="whitespace-pre-wrap break-words">{{ $post->content }}</p>
            </div>

            @if($post->is_ai_generated)
                <p class="mt-4 text-sm font-medium text-gray-700">{{ __('Labeled as made with AI') }}</p>
            @endif

            @if(filled($post->first_comment))
                <div class="mt-4 rounded-lg border border-blue-100 bg-blue-50/60 p-4">
                    <p class="text-sm font-medium text-gray-700">{{ __('First comment (Facebook)') }}</p>
                    <p class="mt-1 whitespace-pre-wrap break-words text-sm text-gray-800">{{ $post->first_comment }}</p>
                </div>
            @endif

            @if($post->hasMedia())
                <div class="mt-4">
                    <img
                        src="{{ $post->getPublicMediaUrl() }}"
                        alt="{{ __('Post image') }}"
                        width="800"
                        height="600"
                        class="max-h-96 w-auto rounded-lg"
                        loading="lazy"
                    >
                </div>
            @endif

            @if($post->hasVideo())
                <div class="mt-4">
                    <video
                        src="{{ $post->getPublicVideoUrl() }}"
                        class="max-h-96 w-auto rounded-lg"
                        controls
                        preload="metadata"
                    ></video>
                    @if($post->youtube_title || $post->youtube_privacy || $post->getYouTubeMadeForKidsOverride() !== null)
                        <p class="mt-2 text-sm text-gray-600">
                            @if($post->youtube_title)
                                <span class="font-medium">{{ __('YouTube title') }}:</span> {{ $post->youtube_title }}
                            @endif
                            @if($post->youtube_privacy)
                                · {{ ucfirst($post->youtube_privacy) }}
                            @endif
                            @if($post->getYouTubeMadeForKidsOverride() !== null)
                                · {{ __('Made for kids') }}: {{ $post->getYouTubeMadeForKidsOverride() ? __('Yes') : __('No') }}
                            @else
                                · {{ __('Made for kids') }}: {{ __('Use channel default') }}
                            @endif
                        </p>
                    @endif
                    @if($post->hasYouTubeThumbnail())
                        <div class="mt-3">
                            <p class="text-sm font-medium text-gray-700 mb-1">{{ __('Custom thumbnail') }}</p>
                            <img src="{{ $post->getPublicYouTubeThumbnailUrl() }}" alt="{{ __('YouTube thumbnail') }}" class="max-h-40 w-auto rounded-lg border border-gray-200">
                        </div>
                    @endif
                    <p class="mt-1 text-xs text-amber-700">{{ __('Videos from unverified Google API projects are forced to private until Google completes the API audit.') }}</p>
                </div>
            @endif

            <div class="mt-6 pt-4 border-t border-gray-200 text-sm text-gray-500">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                    <span>{{ __('Created') }}: {{ $post->created_at->timezone(auth()->user()->timezone ?? config('app.timezone'))->translatedFormat('j M Y, g:i A') }}</span>
                    @if($post->scheduled_at)
                        <span>{{ __('Scheduled for') }}: {{ $post->scheduled_at->timezone($post->timezone)->translatedFormat('j M Y, g:i A') }} ({{ $post->timezone }})</span>
                    @endif
                </div>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 p-6 mb-6">
            <h2 class="text-lg font-semibold text-gray-900 mb-4 text-pretty">{{ __('Channel Status') }}</h2>

            <div class="space-y-4">
                @forelse($post->postChannels as $postChannel)
                    <div class="flex items-center justify-between gap-4 p-4 rounded-lg border border-gray-200">
                        <div class="flex items-center min-w-0">
                            @if($postChannel->socialAccount->avatar_url)
                                <img src="{{ $postChannel->socialAccount->avatar_url }}" alt="" width="40" height="40" class="w-10 h-10 rounded-full shrink-0" loading="lazy">
                            @else
                                <div class="w-10 h-10 rounded-full shrink-0 {{ $postChannel->socialAccount->isFacebookPage() ? 'bg-blue-100' : ($postChannel->socialAccount->isYouTube() ? 'bg-red-100' : 'bg-pink-100') }} flex items-center justify-center" aria-hidden="true">
                                    @include('posts.partials.platform-icon', ['account' => $postChannel->socialAccount])
                                </div>
                            @endif
                            <div class="ml-3 min-w-0">
                                <p class="font-medium text-gray-900 truncate">{{ $postChannel->socialAccount->platform_name }}</p>
                                <p class="text-sm text-gray-500">{{ $postChannel->socialAccount->getPlatformLabel() }}</p>
                            </div>
                        </div>

                        <div class="text-right shrink-0">
                            @if($postChannel->isPublished())
                                <span class="inline-flex items-center px-2 py-1 rounded text-xs font-medium bg-green-100 text-green-800">
                                    {{ __('Published') }}
                                </span>
                                @if($postChannel->permalink)
                                    <a href="{{ $postChannel->permalink }}" target="_blank" rel="noopener noreferrer" class="block text-sm text-indigo-600 hover:text-indigo-500 mt-1 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 rounded">
                                        {{ __('View post') }} →
                                    </a>
                                @endif
                                @if($postChannel->first_comment_id)
                                    <p class="text-xs text-gray-500 mt-1">{{ __('First comment posted') }}</p>
                                @endif
                                @if($postChannel->warning_message)
                                    <p class="text-sm text-amber-700 mt-1 max-w-xs break-words">{{ $postChannel->warning_message }}</p>
                                @elseif($postChannel->first_comment_error)
                                    <p class="text-sm text-amber-700 mt-1 max-w-xs break-words">{{ $postChannel->first_comment_error }}</p>
                                @endif
                            @elseif($postChannel->isFailed())
                                <span class="inline-flex items-center px-2 py-1 rounded text-xs font-medium bg-red-100 text-red-800">
                                    {{ __('Failed') }}
                                </span>
                                @if($postChannel->error_message)
                                    <p class="text-sm text-red-600 mt-1 max-w-xs break-words">{{ $postChannel->error_message }}</p>
                                @endif
                            @elseif($postChannel->isPublishing())
                                <span class="inline-flex items-center px-2 py-1 rounded text-xs font-medium bg-yellow-100 text-yellow-800">
                                    {{ __('Publishing…') }}
                                </span>
                            @else
                                <span class="inline-flex items-center px-2 py-1 rounded text-xs font-medium bg-gray-100 text-gray-800">
                                    {{ __('Pending') }}
                                </span>
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-gray-500">{{ __('Please select at least one channel.') }}</p>
                @endforelse
            </div>
        </div>

        @php
            $publishedChannels = $post->postChannels->filter(
                fn ($channel) => $channel->isPublished() && filled($channel->platform_post_id)
            );
        @endphp

        @if($publishedChannels->isNotEmpty())
            <section class="bg-white rounded-xl border border-gray-200 p-6 mb-6" aria-labelledby="performance-heading" aria-live="polite">
                <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4 mb-2">
                    <div>
                        <h2 id="performance-heading" class="text-lg font-semibold text-gray-900 text-pretty">{{ __('Performance') }}</h2>
                        <p class="text-sm text-gray-500 mt-1">{{ __('Metrics from Meta for published channels.') }}</p>
                    </div>
                    <form action="{{ route('posts.insights.refresh', $post) }}" method="POST">
                        @csrf
                        <button
                            type="submit"
                            class="inline-flex items-center px-3 py-2 border border-gray-300 text-sm font-medium text-gray-700 rounded-lg hover:bg-gray-50 transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                            aria-label="{{ __('Refresh metrics') }}"
                        >
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                            </svg>
                            {{ __('Refresh metrics') }}
                        </button>
                    </form>
                </div>

                <div class="space-y-6 mt-6">
                    @foreach($publishedChannels as $postChannel)
                        <div class="rounded-lg border border-gray-200 p-4">
                            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-4">
                                <div class="min-w-0">
                                    <p class="font-medium text-gray-900 truncate">{{ $postChannel->socialAccount->platform_name }}</p>
                                    <p class="text-sm text-gray-500">{{ $postChannel->socialAccount->getPlatformLabel() }}</p>
                                </div>
                                @if($postChannel->permalink)
                                    <a href="{{ $postChannel->permalink }}" target="_blank" rel="noopener noreferrer" class="text-sm text-indigo-600 hover:text-indigo-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 rounded shrink-0">
                                        {{ __('View post') }} →
                                    </a>
                                @endif
                            </div>

                            @if($postChannel->insights_error && ! $postChannel->hasAnyInsightValue())
                                <p class="text-sm text-amber-800 bg-amber-50 border border-amber-100 rounded-lg px-3 py-2 break-words">
                                    {{ $postChannel->insights_error }}
                                </p>
                            @elseif(! $postChannel->insights_fetched_at)
                                <p class="text-sm text-gray-500">{{ __('No metrics yet. Click Refresh metrics.') }}</p>
                            @else
                                <dl class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                                    <div>
                                        <dt class="text-xs uppercase tracking-wide text-gray-500">{{ __('Reach') }}</dt>
                                        <dd class="mt-1 text-2xl font-semibold text-gray-900 tabular-nums">
                                            {{ $postChannel->insights_reach !== null ? number_format($postChannel->insights_reach) : '—' }}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt class="text-xs uppercase tracking-wide text-gray-500">{{ __('Views') }}</dt>
                                        <dd class="mt-1 text-2xl font-semibold text-gray-900 tabular-nums">
                                            {{ $postChannel->insights_views !== null ? number_format($postChannel->insights_views) : '—' }}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt class="text-xs uppercase tracking-wide text-gray-500">{{ __('Likes') }}</dt>
                                        <dd class="mt-1 text-2xl font-semibold text-gray-900 tabular-nums">
                                            {{ $postChannel->insights_likes !== null ? number_format($postChannel->insights_likes) : '—' }}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt class="text-xs uppercase tracking-wide text-gray-500">{{ __('Comments') }}</dt>
                                        <dd class="mt-1 text-2xl font-semibold text-gray-900 tabular-nums">
                                            {{ $postChannel->insights_comments !== null ? number_format($postChannel->insights_comments) : '—' }}
                                        </dd>
                                    </div>
                                </dl>

                                @if($postChannel->insights_error)
                                    <p class="mt-3 text-sm text-amber-800 bg-amber-50 border border-amber-100 rounded-lg px-3 py-2 break-words">
                                        {{ $postChannel->insights_error }}
                                    </p>
                                @endif

                                <p class="mt-3 text-xs text-gray-500">
                                    {{ __('Updated :time', ['time' => $postChannel->insights_fetched_at->timezone(auth()->user()->timezone ?? config('app.timezone'))->translatedFormat('j M Y, g:i A')]) }}
                                </p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        @php
            $commentableChannels = $post->postChannels->filter(
                fn ($channel) => $channel->isPublished()
                    && filled($channel->platform_post_id)
                    && $channel->socialAccount
                    && ($channel->socialAccount->isFacebookPage() || $channel->socialAccount->isInstagram())
            );
        @endphp

        @if($commentableChannels->isNotEmpty())
            <section class="bg-white rounded-xl border border-gray-200 p-6 mb-6" aria-labelledby="comments-heading">
                <div class="mb-4">
                    <h2 id="comments-heading" class="text-lg font-semibold text-gray-900 text-pretty">{{ __('Comments') }}</h2>
                    <p class="text-sm text-gray-500 mt-1">{{ __('View and reply to comments on published Facebook and Instagram posts.') }}</p>
                </div>

                <div class="space-y-6">
                    @foreach($commentableChannels as $postChannel)
                        @include('posts.partials.channel-comments', ['post' => $post, 'postChannel' => $postChannel])
                    @endforeach
                </div>
            </section>
        @endif

        <div class="flex items-center justify-between gap-4 flex-wrap">
            <div class="flex items-center flex-wrap gap-3">
                @if($post->canBeEdited())
                    <a href="{{ route('posts.edit', $post) }}" class="inline-flex items-center px-4 py-2 border border-gray-300 text-gray-700 font-medium rounded-lg hover:bg-gray-50 transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                        </svg>
                        {{ __('Edit') }}
                    </a>
                @endif

                @if($post->canBeCancelled())
                    <form action="{{ route('posts.cancel', $post) }}" method="POST" class="inline" data-confirm="{{ __('The post will not be published.') }}" data-confirm-title="{{ __('Cancel this scheduled post?') }}" data-confirm-button="{{ __('Cancel post') }}" data-confirm-cancel="{{ __('Keep it') }}">
                        @csrf
                        <button type="submit" class="inline-flex items-center px-4 py-2 border border-gray-300 text-gray-700 font-medium rounded-lg hover:bg-gray-50 transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                            {{ __('Cancel') }}
                        </button>
                    </form>
                @endif

                @if(in_array($post->status, ['draft', 'scheduled', 'failed']))
                    @if($post->postChannels->isNotEmpty())
                        <form
                            action="{{ route('posts.publish-now', $post) }}"
                            method="POST"
                            class="inline"
                            x-data="{ submitting: false }"
                            @submit="if (submitting) { $event.preventDefault(); return; } submitting = true"
                        >
                            @csrf
                            <button
                                type="submit"
                                class="inline-flex items-center px-4 py-2 bg-indigo-600 text-white font-medium rounded-lg hover:bg-indigo-700 transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                                :class="{ 'opacity-60 cursor-not-allowed pointer-events-none': submitting }"
                                :aria-disabled="submitting"
                                :aria-busy="submitting"
                            >
                                <svg x-show="submitting" x-cloak class="animate-spin -ml-0.5 mr-2 h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                                <svg x-show="!submitting" class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8" />
                                </svg>
                                <span x-text="submitting ? @js(__('Publishing…')) : @js(__('Publish Now'))"></span>
                            </button>
                        </form>
                    @else
                        <p class="text-sm text-amber-700">
                            {{ __('Please select at least one channel.') }}
                            @if($post->canBeEdited())
                                <a href="{{ route('posts.edit', $post) }}" class="ml-1 font-medium text-indigo-600 hover:text-indigo-500">{{ __('Edit') }}</a>
                            @endif
                        </p>
                    @endif
                @elseif($post->status === 'publishing')
                    <p class="text-sm text-amber-800 bg-amber-50 border border-amber-100 rounded-lg px-3 py-2" role="status">
                        {{ __('This post is still publishing. Refresh in a moment or wait for the scheduler.') }}
                    </p>
                @endif
            </div>

            <form action="{{ route('posts.destroy', $post) }}" method="POST" class="inline" data-confirm="{{ __('This removes the post from HyperBit Social. Copies already published on the networks are not deleted.') }}" data-confirm-title="{{ __('Delete this post?') }}" data-confirm-button="{{ __('Delete') }}">
                @csrf
                @method('DELETE')
                <button type="submit" class="inline-flex items-center px-4 py-2 text-red-600 font-medium hover:text-red-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-500 rounded">
                    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                    </svg>
                    {{ __('Delete') }}
                </button>
            </form>
        </div>
    </div>
</x-layouts.app>
