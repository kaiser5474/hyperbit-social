<x-layouts.app :title="__('API Tokens')">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="mb-8">
            <nav class="flex items-center space-x-4 mb-4">
                <a href="{{ route('settings') }}" class="text-gray-500 hover:text-gray-700">
                    {{ __('Settings') }}
                </a>
                <span class="text-gray-400">/</span>
                <span class="text-gray-900 font-medium">{{ __('API Tokens') }}</span>
            </nav>
            <h1 class="text-2xl font-bold text-gray-900">{{ __('API Tokens') }}</h1>
            <p class="text-gray-600">{{ __('Manage your personal API tokens for programmatic access.') }}</p>
        </div>

        @if(session('newToken'))
            <div class="bg-green-50 border border-green-200 rounded-xl p-4 mb-6">
                <div class="flex items-start">
                    <svg class="w-5 h-5 text-green-500 mt-0.5 mr-3 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                    </svg>
                    <div class="flex-1">
                        <p class="font-medium text-green-800">{{ __('Copy your new token now. It won\'t be shown again.') }}</p>
                        <div class="mt-2 flex items-center gap-2">
                            <code class="flex-1 bg-white border border-green-300 rounded px-3 py-2 text-sm font-mono text-green-900 break-all select-all">{{ session('newToken') }}</code>
                            <button
                                type="button"
                                onclick="navigator.clipboard.writeText('{{ session('newToken') }}'); this.textContent = '{{ __('Copied!') }}'; setTimeout(() => this.textContent = '{{ __('Copy') }}', 2000);"
                                class="px-3 py-2 bg-green-600 text-white text-sm font-medium rounded hover:bg-green-700 transition whitespace-nowrap"
                            >
                                {{ __('Copy') }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        <div class="bg-white rounded-xl border border-gray-200 p-6 mb-6">
            <h2 class="text-lg font-semibold text-gray-900 mb-4">{{ __('Create New Token') }}</h2>

            <form action="{{ route('settings.api-tokens.store') }}" method="POST">
                @csrf

                <div class="space-y-4">
                    <div>
                        <label for="name" class="block text-sm font-medium text-gray-700 mb-1">
                            {{ __('Token Name') }}
                        </label>
                        <input
                            type="text"
                            id="name"
                            name="name"
                            value="{{ old('name') }}"
                            placeholder="{{ __('e.g., Automation Script') }}"
                            class="w-full rounded-lg border-gray-300 focus:border-indigo-500 focus:ring-indigo-500"
                            required
                        >
                        @error('name')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="expires_at" class="block text-sm font-medium text-gray-700 mb-1">
                            {{ __('Expiration Date') }} <span class="text-gray-400 font-normal">({{ __('optional') }})</span>
                        </label>
                        <input
                            type="date"
                            id="expires_at"
                            name="expires_at"
                            value="{{ old('expires_at') }}"
                            min="{{ now()->addDay()->format('Y-m-d') }}"
                            class="w-full rounded-lg border-gray-300 focus:border-indigo-500 focus:ring-indigo-500"
                        >
                        <p class="mt-1 text-sm text-gray-500">{{ __('Leave empty for a token that never expires.') }}</p>
                        @error('expires_at')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="pt-2">
                        <button type="submit" class="px-4 py-2 bg-indigo-600 text-white font-medium rounded-lg hover:bg-indigo-700 transition">
                            {{ __('Create Token') }}
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200">
                <h2 class="text-lg font-semibold text-gray-900">{{ __('Your Tokens') }}</h2>
            </div>

            @if($tokens->isEmpty())
                <div class="px-6 py-8 text-center text-gray-500">
                    {{ __('You haven\'t created any API tokens yet.') }}
                </div>
            @else
                <div class="divide-y divide-gray-200">
                    @foreach($tokens as $token)
                        <div class="px-6 py-4 flex items-center justify-between">
                            <div>
                                <p class="font-medium text-gray-900">{{ $token->name }}</p>
                                <div class="flex items-center gap-4 text-sm text-gray-500 mt-1">
                                    <span>{{ __('Created') }}: {{ $token->created_at->format('M j, Y') }}</span>
                                    @if($token->last_used_at)
                                        <span>{{ __('Last used') }}: {{ $token->last_used_at->diffForHumans() }}</span>
                                    @else
                                        <span>{{ __('Never used') }}</span>
                                    @endif
                                    @if($token->expires_at)
                                        @if($token->isExpired())
                                            <span class="text-red-600">{{ __('Expired') }}: {{ $token->expires_at->format('M j, Y') }}</span>
                                        @else
                                            <span>{{ __('Expires') }}: {{ $token->expires_at->format('M j, Y') }}</span>
                                        @endif
                                    @else
                                        <span>{{ __('No expiration') }}</span>
                                    @endif
                                </div>
                            </div>
                            <form action="{{ route('settings.api-tokens.destroy', $token) }}" method="POST" data-confirm="{{ __('Any script or integration using this token will stop working right away.') }}" data-confirm-title="{{ __('Revoke this token?') }}" data-confirm-button="{{ __('Revoke') }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-red-600 hover:text-red-800 text-sm font-medium">
                                    {{ __('Revoke') }}
                                </button>
                            </form>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="mt-6 bg-gray-50 rounded-xl border border-gray-200 p-6">
            <h3 class="text-lg font-semibold text-gray-900 mb-2">{{ __('Using API Tokens') }}</h3>
            <p class="text-gray-600 mb-4">{{ __('Include your token in the Authorization header:') }}</p>
            <code class="block bg-gray-800 text-green-400 rounded-lg p-4 text-sm font-mono overflow-x-auto">
                curl -H "Authorization: Bearer YOUR_TOKEN" {{ url('/api/v1/channels') }}
            </code>
            <p class="text-gray-600 mt-4">
                <a href="{{ url('/docs/API.md') }}" target="_blank" class="text-indigo-600 hover:text-indigo-800">
                    {{ __('Read the API documentation') }} →
                </a>
            </p>
        </div>
    </div>
</x-layouts.app>
