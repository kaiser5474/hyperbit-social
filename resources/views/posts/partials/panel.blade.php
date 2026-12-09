@php
    // Query string for links: current filters with overrides, empty values dropped.
    $activeFilters = array_filter([
        'status' => $filters['status'],
        'account' => $filters['account'],
        'platform' => $filters['platform'],
        'media' => $filters['media'],
        'from' => $filters['from'],
        'to' => $filters['to'],
        'q' => $filters['q'],
        'sort' => $filters['sort'] === 'oldest' ? 'oldest' : null,
    ]);
    $withFilters = fn (array $overrides = []) => array_filter(array_merge($activeFilters, $overrides));
    $hasExtraFilters = collect($activeFilters)->except('status')->isNotEmpty();

    $platformLabels = [
        'facebook_page' => 'Facebook',
        'instagram_business' => 'Instagram',
        'youtube' => 'YouTube',
        'threads' => 'Threads',
    ];
    $channelStatus = [
        'pending' => ['label' => __('Channel: pending'), 'class' => 'bg-blue-50 text-blue-700 ring-blue-200', 'dot' => 'bg-blue-500'],
        'publishing' => ['label' => __('Channel: publishing'), 'class' => 'bg-amber-50 text-amber-800 ring-amber-200', 'dot' => 'bg-amber-500'],
        'published' => ['label' => __('Channel: published'), 'class' => 'bg-green-50 text-green-800 ring-green-200', 'dot' => 'bg-green-500'],
        'failed' => ['label' => __('Channel: failed'), 'class' => 'bg-red-50 text-red-700 ring-red-200', 'dot' => 'bg-red-500'],
    ];
@endphp

@if($account)
    <div class="mb-4 flex flex-wrap items-center gap-3 rounded-xl border border-gray-200 bg-white px-4 py-3">
        @php $avatarUrl = $account->getEffectiveAvatarUrl(); @endphp
        @if($avatarUrl)
            <img src="{{ $avatarUrl }}" alt="" class="w-10 h-10 rounded-full object-cover">
        @endif
        <div class="min-w-0">
            <p class="font-medium text-gray-900">{{ $account->platform_name }}</p>
            <p class="flex items-center gap-1.5 text-sm text-gray-500">
                @include('posts.partials.platform-icon', ['account' => $account])
                {{ $account->getPlatformLabel() }}
            </p>
        </div>
        <a href="{{ route('posts.index', $withFilters(['account' => null])) }}" data-posts-nav class="ml-auto inline-flex items-center gap-1 rounded-lg px-3 py-1.5 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            {{ __('Show all accounts') }}
        </a>
    </div>
@endif

<div class="mb-4 flex flex-wrap items-center gap-2">
    @foreach(['' => __('All'), 'scheduled' => __('Scheduled'), 'published' => __('Published'), 'failed' => __('Failed')] as $status => $label)
        <a href="{{ route('posts.index', $withFilters(['status' => $status ?: null])) }}" data-posts-nav class="px-4 py-2 rounded-lg text-sm font-medium {{ $filters['status'] === $status ? 'bg-indigo-100 text-indigo-700' : 'text-gray-500 hover:text-gray-700' }}">
            {{ $label }}
        </a>
    @endforeach
</div>

<form method="GET" action="{{ route('posts.index') }}" data-posts-filter class="mb-6 rounded-xl border border-gray-200 bg-white p-4">
    @if($filters['status'] !== '')
        <input type="hidden" name="status" value="{{ $filters['status'] }}">
    @endif
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6">
        <label class="lg:col-span-2">
            <span class="mb-1 block text-xs font-medium text-gray-500">{{ __('Search') }}</span>
            <div class="relative">
                <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z" /></svg>
                <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="{{ __('Text in the post…') }}" class="w-full rounded-lg border border-gray-300 py-2 pl-9 pr-3 text-sm focus:border-indigo-500 focus:ring-indigo-500">
            </div>
        </label>
        <label>
            <span class="mb-1 block text-xs font-medium text-gray-500">{{ __('Account') }}</span>
            <select name="account" data-autosubmit class="w-full rounded-lg border border-gray-300 py-2 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                <option value="">{{ __('All accounts') }}</option>
                @foreach($accounts as $option)
                    <option value="{{ $option->id }}" @selected((int) $filters['account'] === $option->id)>{{ $option->platform_name }} · {{ $platformLabels[$option->platform] ?? $option->platform }}</option>
                @endforeach
            </select>
        </label>
        <label>
            <span class="mb-1 block text-xs font-medium text-gray-500">{{ __('Network') }}</span>
            <select name="platform" data-autosubmit class="w-full rounded-lg border border-gray-300 py-2 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                <option value="">{{ __('All networks') }}</option>
                @foreach($platformLabels as $value => $label)
                    <option value="{{ $value }}" @selected($filters['platform'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>
            <span class="mb-1 block text-xs font-medium text-gray-500">{{ __('Content type') }}</span>
            <select name="media" data-autosubmit class="w-full rounded-lg border border-gray-300 py-2 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                <option value="">{{ __('Any') }}</option>
                <option value="image" @selected($filters['media'] === 'image')>{{ __('With image') }}</option>
                <option value="video" @selected($filters['media'] === 'video')>{{ __('With video') }}</option>
                <option value="text" @selected($filters['media'] === 'text')>{{ __('Text only') }}</option>
            </select>
        </label>
        <label>
            <span class="mb-1 block text-xs font-medium text-gray-500">{{ __('Order') }}</span>
            <select name="sort" data-autosubmit class="w-full rounded-lg border border-gray-300 py-2 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                <option value="newest">{{ __('Newest first') }}</option>
                <option value="oldest" @selected($filters['sort'] === 'oldest')>{{ __('Oldest first') }}</option>
            </select>
        </label>
        <label>
            <span class="mb-1 block text-xs font-medium text-gray-500">{{ __('From') }}</span>
            <input type="date" name="from" value="{{ $filters['from'] }}" data-autosubmit class="w-full rounded-lg border border-gray-300 py-2 text-sm focus:border-indigo-500 focus:ring-indigo-500">
        </label>
        <label>
            <span class="mb-1 block text-xs font-medium text-gray-500">{{ __('To') }}</span>
            <input type="date" name="to" value="{{ $filters['to'] }}" data-autosubmit class="w-full rounded-lg border border-gray-300 py-2 text-sm focus:border-indigo-500 focus:ring-indigo-500">
        </label>
        <div class="flex items-end gap-2 sm:col-span-2 lg:col-span-4 lg:justify-end">
            @if($hasExtraFilters)
                <a href="{{ route('posts.index', array_filter(['status' => $filters['status']])) }}" data-posts-nav class="rounded-lg px-4 py-2 text-sm font-medium text-gray-600 hover:bg-gray-100">{{ __('Clear filters') }}</a>
            @endif
            <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">{{ __('Search') }}</button>
        </div>
    </div>
</form>

<p class="mb-3 text-sm text-gray-500">{{ trans_choice(':count post|:count posts', $posts->total(), ['count' => $posts->total()]) }}</p>

@if($posts->isEmpty())
    <div class="bg-white rounded-xl border border-gray-200 p-12 text-center">
        <svg class="w-16 h-16 text-gray-300 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
        </svg>
        @if($hasExtraFilters || $filters['status'] !== '')
            <h3 class="text-lg font-medium text-gray-900 mb-2">{{ __('No posts match these filters') }}</h3>
            <a href="{{ route('posts.index') }}" data-posts-nav class="text-indigo-600 hover:text-indigo-500">{{ __('Clear filters') }}</a>
        @else
            <h3 class="text-lg font-medium text-gray-900 mb-2">{{ __('No posts yet') }}</h3>
            <p class="text-gray-500 mb-6">{{ __('Create your first post to get started.') }}</p>
            <a href="{{ route('posts.create') }}" class="inline-flex items-center px-4 py-2 bg-indigo-600 text-white font-medium rounded-lg hover:bg-indigo-700 transition">
                {{ __('Create Your First Post') }}
            </a>
        @endif
    </div>
@else
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="divide-y divide-gray-200">
            @foreach($posts as $post)
                @php
                    $shownAt = $post->published_at ?? $post->scheduled_at ?? $post->created_at;
                    $dateLabel = $post->published_at ? __('Published on') : ($post->scheduled_at ? __('Scheduled for') : __('Created on'));
                @endphp
                <div class="group relative p-5 sm:p-6 transition hover:bg-gray-50">
                    <a href="{{ route('posts.show', $post) }}" class="absolute inset-0" aria-label="{{ __('View post') }}"></a>
                    <div class="flex items-start gap-4">
                        <div class="min-w-0 flex-1">
                            <div class="mb-2 flex flex-wrap items-center gap-x-3 gap-y-1">
                                <span class="inline-flex items-center px-2 py-1 rounded text-xs font-medium {{ $post->getStatusBadgeClass() }}">
                                    {{ $post->getStatusLabel() }}
                                </span>
                                <span class="text-sm text-gray-500">
                                    {{ $dateLabel }} {{ $shownAt->copy()->timezone($timezone)->locale(app()->getLocale())->isoFormat('D MMM YYYY, HH:mm') }}
                                </span>
                                @if($post->hasVideo())
                                    <span class="inline-flex items-center gap-1 text-xs text-gray-500">
                                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z" /></svg>
                                        {{ __('Video') }}
                                    </span>
                                @elseif($post->hasMedia())
                                    <span class="inline-flex items-center gap-1 text-xs text-gray-500">
                                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" /></svg>
                                        {{ __('Image') }}
                                    </span>
                                @endif
                            </div>

                            <p class="text-gray-900 line-clamp-2 group-hover:text-indigo-900">{{ Str::limit($post->content, 220) }}</p>

                            @if($post->channels->isNotEmpty())
                                <div class="mt-3 flex flex-wrap items-center gap-2">
                                    @foreach($post->channels as $channel)
                                        @php $cs = $channelStatus[$channel->pivot->status] ?? $channelStatus['pending']; @endphp
                                        <span class="relative z-10 inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs ring-1 {{ $cs['class'] }}" title="{{ $cs['label'] }}{{ $channel->pivot->error_message ? ': '.$channel->pivot->error_message : '' }}">
                                            @include('posts.partials.platform-icon', ['account' => $channel, 'size' => 'w-3.5 h-3.5'])
                                            <span class="font-medium text-gray-800">{{ $channel->platform_name }}</span>
                                            <span class="h-1.5 w-1.5 rounded-full {{ $cs['dot'] }}"></span>
                                            <span>{{ $cs['label'] }}</span>
                                            @if($channel->pivot->permalink)
                                                <a href="{{ $channel->pivot->permalink }}" target="_blank" rel="noopener" class="ml-0.5 inline-flex items-center gap-0.5 font-medium text-indigo-600 hover:text-indigo-800">
                                                    {{ __('View') }}
                                                    <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" /></svg>
                                                </a>
                                            @endif
                                        </span>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                        @if($post->hasMedia())
                            <img src="{{ $post->getPublicMediaUrl() }}" alt="" class="h-16 w-16 flex-none rounded-lg object-cover">
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <div class="mt-6" data-posts-pagination>
        {{ $posts->links() }}
    </div>
@endif
