<x-layouts.app :title="__('Connected Accounts')">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between mb-8">
            <div>
                <h1 class="text-2xl font-bold text-gray-900">{{ __('Connected Accounts') }}</h1>
                <p class="text-gray-600">{{ __('Manage your Facebook Pages, Instagram, and YouTube accounts.') }}</p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('auth.google') }}" class="inline-flex items-center px-4 py-2 bg-red-600 text-white font-medium rounded-lg hover:bg-red-700 transition">
                    <svg class="w-5 h-5 mr-2" fill="currentColor" viewBox="0 0 24 24">
                        <path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/>
                    </svg>
                    {{ __('Connect YouTube') }}
                </a>
                <a href="{{ route('accounts.connect') }}" class="inline-flex items-center px-4 py-2 bg-indigo-600 text-white font-medium rounded-lg hover:bg-indigo-700 transition">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                    </svg>
                    {{ __('Connect Meta') }}
                </a>
            </div>
        </div>

        <div class="mb-6 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            {{ __('Videos uploaded from unverified Google API projects are forced to private until Google completes the API audit.') }}
        </div>

        @if($accounts->isEmpty())
            <div class="bg-white rounded-xl border border-gray-200 p-12 text-center">
                <svg class="w-16 h-16 text-gray-300 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                </svg>
                <h3 class="text-lg font-medium text-gray-900 mb-2">{{ __('No accounts connected') }}</h3>
                <p class="text-gray-500 mb-6">{{ __('Connect your Facebook Pages, Instagram, or YouTube channels to start scheduling posts.') }}</p>
                <div class="flex items-center justify-center gap-3">
                    <a href="{{ route('auth.google') }}" class="inline-flex items-center px-4 py-2 bg-red-600 text-white font-medium rounded-lg hover:bg-red-700 transition">
                        {{ __('Connect YouTube') }}
                    </a>
                    <a href="{{ route('accounts.connect') }}" class="inline-flex items-center px-4 py-2 bg-indigo-600 text-white font-medium rounded-lg hover:bg-indigo-700 transition">
                        {{ __('Connect Meta') }}
                    </a>
                </div>
            </div>
        @else
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                @foreach($accounts as $account)
                    <div class="group relative bg-white rounded-xl border border-gray-200 p-6 transition hover:border-indigo-300 hover:shadow-md">
                        <a href="{{ route('posts.index', ['account' => $account->id]) }}" class="absolute inset-0 z-0 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500" aria-label="{{ __('View posts of :name', ['name' => $account->platform_name]) }}"></a>
                        <div class="flex items-start justify-between">
                            <div class="flex items-center">
                                <div class="relative flex-none">
                                @php $avatarUrl = $account->getEffectiveAvatarUrl(); @endphp
                                @if($avatarUrl)
                                    <img src="{{ $avatarUrl }}"
                                         alt="{{ $account->platform_name }}"
                                         class="w-12 h-12 rounded-full object-cover"
                                         onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
                                    <div class="w-12 h-12 rounded-full {{ $account->isFacebookPage() ? 'bg-blue-100' : ($account->isYouTube() ? 'bg-red-100' : 'bg-pink-100') }} items-center justify-center hidden">
                                        @if($account->isFacebookPage())
                                            <svg class="w-6 h-6 text-blue-600" fill="currentColor" viewBox="0 0 24 24">
                                                <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/>
                                            </svg>
                                        @elseif($account->isYouTube())
                                            <svg class="w-6 h-6 text-red-600" fill="currentColor" viewBox="0 0 24 24">
                                                <path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/>
                                            </svg>
                                        @else
                                            <svg class="w-6 h-6 text-pink-600" fill="currentColor" viewBox="0 0 24 24">
                                                <path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zM12 0C8.741 0 8.333.014 7.053.072 2.695.272.273 2.69.073 7.052.014 8.333 0 8.741 0 12c0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98C8.333 23.986 8.741 24 12 24c3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98C15.668.014 15.259 0 12 0zm0 5.838a6.162 6.162 0 100 12.324 6.162 6.162 0 000-12.324zM12 16a4 4 0 110-8 4 4 0 010 8zm6.406-11.845a1.44 1.44 0 100 2.881 1.44 1.44 0 000-2.881z"/>
                                            </svg>
                                        @endif
                                    </div>
                                @else
                                    <div class="w-12 h-12 rounded-full {{ $account->isFacebookPage() ? 'bg-blue-100' : ($account->isYouTube() ? 'bg-red-100' : 'bg-pink-100') }} flex items-center justify-center">
                                        @if($account->isFacebookPage())
                                            <svg class="w-6 h-6 text-blue-600" fill="currentColor" viewBox="0 0 24 24">
                                                <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/>
                                            </svg>
                                        @elseif($account->isYouTube())
                                            <svg class="w-6 h-6 text-red-600" fill="currentColor" viewBox="0 0 24 24">
                                                <path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/>
                                            </svg>
                                        @else
                                            <svg class="w-6 h-6 text-pink-600" fill="currentColor" viewBox="0 0 24 24">
                                                <path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zM12 0C8.741 0 8.333.014 7.053.072 2.695.272.273 2.69.073 7.052.014 8.333 0 8.741 0 12c0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98C8.333 23.986 8.741 24 12 24c3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98C15.668.014 15.259 0 12 0zm0 5.838a6.162 6.162 0 100 12.324 6.162 6.162 0 000-12.324zM12 16a4 4 0 110-8 4 4 0 010 8zm6.406-11.845a1.44 1.44 0 100 2.881 1.44 1.44 0 000-2.881z"/>
                                            </svg>
                                        @endif
                                    </div>
                                @endif
                                    <span class="absolute -bottom-1 -right-1 flex h-5 w-5 items-center justify-center rounded-full bg-white shadow ring-1 ring-gray-200">
                                        @include('posts.partials.platform-icon', ['account' => $account, 'size' => 'w-3 h-3'])
                                    </span>
                                </div>
                                <div class="ml-4 min-w-0">
                                    <h3 class="font-medium text-gray-900 group-hover:text-indigo-700">{{ $account->platform_name }}</h3>
                                    <p class="flex items-center gap-1.5 text-sm text-gray-500">
                                        @include('posts.partials.platform-icon', ['account' => $account])
                                        {{ $account->getPlatformLabel() }}
                                    </p>
                                </div>
                            </div>
                            <span class="relative z-10 inline-flex items-center px-2 py-1 rounded text-xs font-medium {{ $account->is_active ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' }}">
                                {{ $account->is_active ? __('Active') : __('Inactive') }}
                            </span>
                        </div>

                        @if($account->last_error)
                            <div class="mt-4 p-3 bg-red-50 border border-red-200 rounded-lg">
                                <p class="text-sm text-red-700">{{ $account->last_error }}</p>
                            </div>
                        @endif

                        @if($account->isYouTube())
                            <form action="{{ route('accounts.update', $account) }}" method="POST" class="relative z-10 mt-4 rounded-lg border border-gray-100 bg-gray-50 p-3">
                                @csrf
                                @method('PUT')
                                <label class="flex items-start gap-3 cursor-pointer">
                                    <input type="hidden" name="youtube_made_for_kids" value="0">
                                    <input type="checkbox" name="youtube_made_for_kids" value="1"
                                           class="mt-1 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"
                                           @checked(old('youtube_made_for_kids', $account->youtube_made_for_kids))
                                           onchange="this.form.submit()">
                                    <span>
                                        <span class="block text-sm font-medium text-gray-900">{{ __('Made for kids (channel default)') }}</span>
                                        <span class="block text-xs text-gray-500 mt-0.5">{{ __('Used for new YouTube uploads unless a post overrides it. Required for children’s channels such as Amaya Gamer.') }}</span>
                                    </span>
                                </label>
                            </form>
                        @endif

                        <div class="mt-6 flex items-center justify-between">
                            <div class="text-sm text-gray-500">
                                <span class="font-medium text-gray-700">{{ trans_choice(':count post|:count posts', $account->posts_count, ['count' => $account->posts_count]) }}</span>
                                ·
                                @if($account->last_used_at)
                                    {{ __('Last used') }}: {{ $account->last_used_at->diffForHumans() }}
                                @else
                                    {{ __('Never used') }}
                                @endif
                            </div>
                            <div class="relative z-10 flex items-center space-x-2">
                                <form action="{{ route('accounts.refresh', $account) }}" method="POST" class="inline">
                                    @csrf
                                    <button type="submit" class="text-gray-400 hover:text-indigo-600" title="{{ __('Refresh Token') }}">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                        </svg>
                                    </button>
                                </form>
                                <form action="{{ route('accounts.destroy', $account) }}" method="POST" class="inline" data-confirm="{{ __('Posts already published stay on :name, but the history and scheduled posts of this account in HyperBit Social will be removed. To use it again you will have to reconnect it.', ['name' => $account->platform_name]) }}"
                                      data-confirm-title="{{ __('Disconnect :name?', ['name' => $account->platform_name]) }}"
                                      data-confirm-button="{{ __('Disconnect') }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-gray-400 hover:text-red-600" title="{{ __('Disconnect') }}">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                        </svg>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</x-layouts.app>
