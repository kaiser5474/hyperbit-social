<x-layouts.app :title="__('Create Post')">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="mb-8">
            <a href="{{ route('posts.index') }}" class="text-indigo-600 hover:text-indigo-500 text-sm">
                ← {{ __('Back to Posts') }}
            </a>
            <h1 class="text-2xl font-bold text-gray-900 mt-2">{{ __('Create Post') }}</h1>
        </div>

        <form action="{{ route('posts.store') }}" method="POST" enctype="multipart/form-data" x-data="postComposer()" @submit="handleSubmit($event)">
            @csrf

            <div class="bg-white rounded-xl border border-gray-200 p-6 mb-6">
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('Content') }}</label>
                <textarea
                    name="content"
                    rows="6"
                    x-model="content"
                    class="w-full rounded-lg border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 px-3 py-2"
                    placeholder="{{ __('What do you want to share?') }}"
                    required
                >{{ old('content') }}</textarea>
                <div class="mt-2 flex items-center justify-between text-sm">
                    <div class="flex items-center space-x-4 text-gray-500">
                        <span :class="{ 'text-red-500': content.length > 63206 }">
                            <span x-text="content.length"></span>/63,206
                        </span>
                        <span>FB: <span x-text="Math.min(content.length, 63206)"></span></span>
                        <span>IG: <span x-text="Math.min(content.length, 2200)"></span>/2,200</span>
                    </div>
                </div>
                @error('content')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="bg-white rounded-xl border p-6 mb-6" :class="instagramMediaError ? 'border-red-400' : 'border-gray-200'" x-ref="mediaSection">
                <label class="block text-sm font-medium text-gray-700 mb-2">
                    {{ __('Image (optional)') }}
                    <span x-show="hasInstagramSelected && !videoPreview" x-cloak class="text-red-500">*</span>
                </label>
                <div class="mt-1 flex justify-center px-6 pt-5 pb-6 border-2 border-dashed rounded-lg" :class="instagramMediaError && !videoPreview ? 'border-red-300 bg-red-50' : 'border-gray-300'" x-show="!imagePreview">
                    <div class="space-y-1 text-center">
                        <svg class="mx-auto h-12 w-12 text-gray-400" stroke="currentColor" fill="none" viewBox="0 0 48 48">
                            <path d="M28 8H12a4 4 0 00-4 4v20m32-12v8m0 0v8a4 4 0 01-4 4H12a4 4 0 01-4-4v-4m32-4l-3.172-3.172a4 4 0 00-5.656 0L28 28M8 32l9.172-9.172a4 4 0 015.656 0L28 28m0 0l4 4m4-24h8m-4-4v8m-12 4h.02" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                        <div class="flex text-sm text-gray-600">
                            <label class="relative cursor-pointer bg-white rounded-md font-medium text-indigo-600 hover:text-indigo-500 focus-within:outline-none">
                                <span>{{ __('Upload an image') }}</span>
                                <input type="file" name="media" class="sr-only" accept="image/jpeg,image/png,image/gif" @change="previewImage">
                            </label>
                            <p class="pl-1">{{ __('or drag and drop') }}</p>
                        </div>
                        <p class="text-xs text-gray-500">{{ __('PNG, JPG, GIF up to 10MB') }}</p>
                        <p class="text-xs" :class="hasInstagramSelected && !videoPreview ? 'text-red-600 font-medium' : 'text-amber-600'">
                            <span x-show="!hasInstagramSelected">{{ __('Note: Instagram posts require an image or a Reel video') }}</span>
                            <span x-show="hasInstagramSelected && !videoPreview" x-cloak>{{ __('Required: Instagram posts need an image or a Reel video') }}</span>
                            <span x-show="hasInstagramSelected && videoPreview" x-cloak>{{ __('Video selected — Instagram will publish as a Reel') }}</span>
                        </p>
                    </div>
                </div>
                <div x-show="imagePreview" class="relative">
                    <img :src="imagePreview" class="max-h-64 rounded-lg mx-auto">
                    <button type="button" @click="removeImage" class="absolute top-2 right-2 bg-red-500 text-white rounded-full p-1 hover:bg-red-600">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
                <p x-show="instagramMediaError" x-cloak class="mt-3 text-sm text-red-600" role="alert">
                    {{ __('Instagram posts require an image or video. Please upload media or deselect the Instagram channel.') }}
                </p>
                @error('media')
                    <p class="mt-1 text-sm text-red-600" x-show="!instagramMediaError">{{ $message }}</p>
                @enderror
            </div>

            <div class="bg-white rounded-xl border p-6 mb-6" :class="youtubeVideoError ? 'border-red-400' : 'border-gray-200'" x-ref="videoSection">
                <label class="block text-sm font-medium text-gray-700 mb-2">
                    {{ __('Video (YouTube / Reels)') }}
                    <span x-show="hasYouTubeSelected" x-cloak class="text-red-500">*</span>
                </label>
                <div class="mt-1 flex justify-center px-6 pt-5 pb-6 border-2 border-dashed rounded-lg" :class="youtubeVideoError ? 'border-red-300 bg-red-50' : 'border-gray-300'" x-show="!videoPreview">
                    <div class="space-y-1 text-center">
                        <div class="flex text-sm text-gray-600 justify-center">
                            <label class="relative cursor-pointer bg-white rounded-md font-medium text-indigo-600 hover:text-indigo-500">
                                <span>{{ __('Upload a video') }}</span>
                                <input type="file" name="video" class="sr-only" accept="video/mp4,video/quicktime,video/webm,video/x-msvideo,video/x-matroska" @change="previewVideo">
                            </label>
                        </div>
                        <p class="text-xs text-gray-500">{{ __('MP4, MOV, WebM up to 100MB (shared hosting limit)') }}</p>
                        <p class="text-xs text-gray-500">{{ __('Reels tip: vertical 9:16, about 3–90 seconds, MP4 H.264/AAC') }}</p>
                        <p class="text-xs" :class="hasYouTubeSelected ? 'text-red-600 font-medium' : 'text-amber-600'">
                            <span x-show="!hasYouTubeSelected">{{ __('Note: YouTube requires a video; Facebook/Instagram publish video as a Reel') }}</span>
                            <span x-show="hasYouTubeSelected" x-cloak>{{ __('Required: YouTube posts must include a video') }}</span>
                        </p>
                    </div>
                </div>
                <div x-show="videoPreview" class="relative">
                    <video :src="videoPreview" class="max-h-64 rounded-lg mx-auto" controls></video>
                    <button type="button" @click="removeVideo" class="absolute top-2 right-2 bg-red-500 text-white rounded-full p-1 hover:bg-red-600">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                    <p class="mt-2 text-sm text-gray-500 text-center" x-text="videoFileName"></p>
                </div>
                <p x-show="youtubeVideoError" x-cloak class="mt-3 text-sm text-red-600" role="alert">
                    {{ __('YouTube posts require a video. Please upload a video or deselect the YouTube channel.') }}
                </p>
                @error('video')
                    <p class="mt-1 text-sm text-red-600" x-show="!youtubeVideoError">{{ $message }}</p>
                @enderror

                <div x-show="hasYouTubeSelected" x-cloak class="mt-6 space-y-4 border-t border-gray-100 pt-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('YouTube title') }}</label>
                        <input type="text" name="youtube_title" maxlength="100" value="{{ old('youtube_title') }}"
                               class="w-full rounded-lg border-gray-300 focus:border-indigo-500 focus:ring-indigo-500"
                               placeholder="{{ __('Defaults to the first line of content') }}">
                        <p class="mt-1 text-xs text-gray-500">{{ __('Max 100 characters. Defaults from the first line of content.') }}</p>
                        @error('youtube_title')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('Privacy') }}</label>
                        <select name="youtube_privacy" class="rounded-lg border-gray-300 focus:border-indigo-500 focus:ring-indigo-500">
                            <option value="public" {{ old('youtube_privacy', 'public') === 'public' ? 'selected' : '' }}>{{ __('Public') }}</option>
                            <option value="unlisted" {{ old('youtube_privacy') === 'unlisted' ? 'selected' : '' }}>{{ __('Unlisted') }}</option>
                            <option value="private" {{ old('youtube_privacy') === 'private' ? 'selected' : '' }}>{{ __('Private') }}</option>
                        </select>
                        <p class="mt-1 text-xs text-amber-700">{{ __('Videos from unverified Google API projects are forced to private until Google completes the API audit.') }}</p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('Tags (optional)') }}</label>
                        <input type="text" name="youtube_tags" value="{{ old('youtube_tags') }}"
                               class="w-full rounded-lg border-gray-300 focus:border-indigo-500 focus:ring-indigo-500"
                               placeholder="{{ __('comma,separated,tags') }}">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('Made for kids') }}</label>
                        <select name="youtube_made_for_kids" class="rounded-lg border-gray-300 focus:border-indigo-500 focus:ring-indigo-500">
                            <option value="" {{ old('youtube_made_for_kids', '') === '' ? 'selected' : '' }}>{{ __('Use channel default') }}</option>
                            <option value="1" {{ old('youtube_made_for_kids') === '1' ? 'selected' : '' }}>{{ __('Yes') }}</option>
                            <option value="0" {{ old('youtube_made_for_kids') === '0' ? 'selected' : '' }}>{{ __('No') }}</option>
                        </select>
                        <p class="mt-1 text-xs text-gray-500">{{ __('Leave as channel default for children’s channels, or override per post.') }}</p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('Custom thumbnail (optional)') }}</label>
                        <input type="file" name="thumbnail" accept="image/jpeg,image/png"
                               class="block w-full text-sm text-gray-600 file:mr-3 file:rounded-lg file:border-0 file:bg-indigo-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-indigo-700 hover:file:bg-indigo-100">
                        <p class="mt-1 text-xs text-gray-500">{{ __('JPG or PNG, max 2MB. YouTube only allows custom thumbnails on verified channels.') }}</p>
                        @error('thumbnail')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-xl border border-gray-200 p-6 mb-6">
                <input type="hidden" name="is_ai_generated" value="0">
                <label class="flex items-center cursor-pointer">
                    <input type="checkbox" name="is_ai_generated" value="1" @checked(old('is_ai_generated'))
                           class="w-5 h-5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                    <span class="ml-3 text-sm font-medium text-gray-700">{{ __('Label as made with AI') }}</span>
                </label>
                <p class="mt-1 text-xs text-gray-500">{{ __('Tells Facebook, Instagram, and YouTube that this post contains AI-generated or AI-altered content. Each network decides how the label is shown.') }}</p>
                @error('is_ai_generated')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div x-show="hasFacebookSelected" x-cloak class="bg-white rounded-xl border border-gray-200 p-6 mb-6">
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('First comment (Facebook)') }}</label>
                <textarea
                    name="first_comment"
                    rows="3"
                    maxlength="8000"
                    class="w-full rounded-lg border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 px-3 py-2"
                    placeholder="{{ __('Optional: post a comment right after publishing (e.g. article link with UTM)') }}"
                >{{ old('first_comment') }}</textarea>
                <p class="mt-1 text-xs text-gray-500">{{ __('Only used for Facebook Pages. Max 8,000 characters. Requires pages_manage_engagement.') }}</p>
                @error('first_comment')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="bg-white rounded-xl border p-6 mb-6" :class="channelError ? 'border-red-400' : 'border-gray-200'" x-ref="channelsSection">
                <label class="block text-sm font-medium text-gray-700 mb-4">
                    {{ __('Select Channels') }}
                    <span class="text-red-500">*</span>
                </label>
                <div class="space-y-3">
                    @foreach($accounts as $account)
                        @php $avatarUrl = $account->getEffectiveAvatarUrl(); @endphp
                        <label class="flex items-center p-3 rounded-lg border border-gray-200 hover:bg-gray-50 cursor-pointer">
                            <input type="checkbox" name="channels[]" value="{{ $account->id }}" x-model.number="selectedChannels" @change="handleChannelChange" class="w-5 h-5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                            <div class="ml-3 flex items-center">
                                @if($avatarUrl)
                                    <img src="{{ $avatarUrl }}"
                                         alt="{{ $account->platform_name }}"
                                         class="w-8 h-8 rounded-full object-cover"
                                         onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
                                    <div class="w-8 h-8 rounded-full {{ $account->isFacebookPage() ? 'bg-blue-100' : ($account->isYouTube() ? 'bg-red-100' : 'bg-pink-100') }} items-center justify-center hidden">
                                        @include('posts.partials.platform-icon', ['account' => $account])
                                    </div>
                                @else
                                    <div class="w-8 h-8 rounded-full {{ $account->isFacebookPage() ? 'bg-blue-100' : ($account->isYouTube() ? 'bg-red-100' : 'bg-pink-100') }} flex items-center justify-center">
                                        @include('posts.partials.platform-icon', ['account' => $account])
                                    </div>
                                @endif
                                <div class="ml-2">
                                    <p class="text-sm font-medium text-gray-900">{{ $account->platform_name }}</p>
                                    <p class="text-xs text-gray-500">{{ $account->getPlatformLabel() }}</p>
                                </div>
                            </div>
                        </label>
                    @endforeach
                </div>
                <p x-show="channelError" x-cloak class="mt-3 text-sm text-red-600" role="alert">
                    {{ __('Please select at least one channel.') }}
                </p>
                @error('channels')
                    <p class="mt-3 text-sm text-red-600" x-show="!channelError">{{ $message }}</p>
                @enderror
            </div>

            <div class="bg-white rounded-xl border border-gray-200 p-6 mb-6">
                <label class="block text-sm font-medium text-gray-700 mb-4">{{ __('When to publish') }}</label>

                <input type="hidden" name="action" :value="publishAction">

                <div class="space-y-4">
                    <label class="flex items-center" :class="{ 'opacity-60 pointer-events-none': submitting }">
                        <input type="radio" value="publish_now" class="w-4 h-4 text-indigo-600 focus:ring-indigo-500" {{ old('action') === 'publish_now' ? 'checked' : '' }} x-model="publishAction">
                        <span class="ml-2 text-gray-700">{{ __('Publish now') }}</span>
                    </label>

                    <label class="flex items-center" :class="{ 'opacity-60 pointer-events-none': submitting }">
                        <input type="radio" value="schedule" class="w-4 h-4 text-indigo-600 focus:ring-indigo-500" {{ old('action', 'schedule') === 'schedule' ? 'checked' : '' }} x-model="publishAction">
                        <span class="ml-2 text-gray-700">{{ __('Schedule for later') }}</span>
                    </label>

                    <div x-show="publishAction === 'schedule'" x-collapse class="ml-6 space-y-4">
                        <div>
                            <label class="block text-sm text-gray-600 mb-1">{{ __('Date and Time') }}</label>
                            <input type="datetime-local" name="scheduled_at" value="{{ old('scheduled_at') }}" class="rounded-lg border-gray-300 focus:border-indigo-500 focus:ring-indigo-500">
                        </div>
                        <div>
                            <label class="block text-sm text-gray-600 mb-1">{{ __('Timezone') }}</label>
                            <select name="timezone" class="rounded-lg border-gray-300 focus:border-indigo-500 focus:ring-indigo-500">
                                @foreach(['America/New_York' => 'Eastern Time', 'America/Chicago' => 'Central Time', 'America/Denver' => 'Mountain Time', 'America/Los_Angeles' => 'Pacific Time', 'America/Mexico_City' => 'Mexico City', 'Europe/Madrid' => 'Madrid', 'UTC' => 'UTC'] as $tz => $label)
                                    <option value="{{ $tz }}" {{ old('timezone', auth()->user()->timezone) === $tz ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <p x-show="hasYouTubeSelected && publishAction === 'publish_now'" x-cloak class="text-sm text-amber-700">
                        {{ __('YouTube uploads are queued and processed by the scheduler (shared hosting safe).') }}
                    </p>
                </div>
                @error('scheduled_at')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex items-center justify-end space-x-4">
                <a href="{{ route('posts.index') }}" class="px-4 py-2 text-gray-700 font-medium hover:text-gray-900" :class="{ 'pointer-events-none opacity-50': submitting }">
                    {{ __('Cancel') }}
                </a>
                <button
                    type="submit"
                    class="inline-flex items-center px-6 py-2 bg-indigo-600 text-white font-medium rounded-lg hover:bg-indigo-700 transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                    :class="{ 'opacity-60 cursor-not-allowed pointer-events-none': submitting }"
                    :aria-disabled="submitting"
                    :aria-busy="submitting"
                >
                    <svg x-show="submitting" x-cloak class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                    <span x-show="!submitting && publishAction === 'publish_now'">{{ __('Publish Now') }}</span>
                    <span x-show="!submitting && publishAction === 'schedule'">{{ __('Schedule Post') }}</span>
                    <span x-show="submitting && publishAction === 'publish_now'" x-cloak>{{ __('Publishing…') }}</span>
                    <span x-show="submitting && publishAction === 'schedule'" x-cloak>{{ __('Scheduling…') }}</span>
                </button>
            </div>
            <p x-show="submitting && publishAction === 'publish_now'" x-cloak class="mt-3 text-sm text-gray-500 text-right" role="status" aria-live="polite">
                {{ __('Publishing. Keep this tab open…') }}
            </p>
        </form>
    </div>

    <script>
        function postComposer() {
            const instagramChannelIds = @json($accounts->filter(fn($a) => $a->isInstagram())->pluck('id')->values()->all());
            const youtubeChannelIds = @json($accounts->filter(fn($a) => $a->isYouTube())->pluck('id')->values()->all());
            const facebookChannelIds = @json($accounts->filter(fn($a) => $a->isFacebookPage())->pluck('id')->values()->all());

            return {
                content: @json(old('content', '')),
                imagePreview: null,
                videoPreview: null,
                videoFileName: '',
                publishAction: '{{ old('action', 'schedule') }}',
                selectedChannels: @json(array_values(array_map('intval', (array) old('channels', [])))),
                channelError: @json($errors->has('channels')),
                instagramMediaError: @json($errors->has('media') && str_contains($errors->first('media') ?? '', 'Instagram')),
                youtubeVideoError: @json($errors->has('video') && str_contains($errors->first('video') ?? '', 'YouTube')),
                submitting: false,

                get hasInstagramSelected() {
                    return this.selectedChannels.some(id => instagramChannelIds.includes(id));
                },

                get hasYouTubeSelected() {
                    return this.selectedChannels.some(id => youtubeChannelIds.includes(id));
                },

                get hasFacebookSelected() {
                    return this.selectedChannels.some(id => facebookChannelIds.includes(id));
                },

                get needsMediaForInstagram() {
                    return this.hasInstagramSelected && !this.imagePreview && !this.videoPreview;
                },

                get needsVideoForYouTube() {
                    return this.hasYouTubeSelected && !this.videoPreview;
                },

                handleSubmit(event) {
                    if (this.selectedChannels.length === 0) {
                        event.preventDefault();
                        this.channelError = true;
                        this.instagramMediaError = false;
                        this.youtubeVideoError = false;
                        this.$refs.channelsSection?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        return;
                    }

                    this.channelError = false;

                    if (this.needsMediaForInstagram) {
                        event.preventDefault();
                        this.instagramMediaError = true;
                        this.$refs.mediaSection?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        return;
                    }

                    this.instagramMediaError = false;

                    if (this.needsVideoForYouTube) {
                        event.preventDefault();
                        this.youtubeVideoError = true;
                        this.$refs.videoSection?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        return;
                    }

                    this.youtubeVideoError = false;

                    if (this.submitting) {
                        event.preventDefault();
                        return;
                    }

                    this.submitting = true;
                },

                handleChannelChange() {
                    this.channelError = this.selectedChannels.length === 0;
                    if (!this.needsMediaForInstagram) {
                        this.instagramMediaError = false;
                    }
                    if (!this.needsVideoForYouTube) {
                        this.youtubeVideoError = false;
                    }
                },

                previewImage(event) {
                    const file = event.target.files[0];
                    if (file) {
                        const reader = new FileReader();
                        reader.onload = (e) => {
                            this.imagePreview = e.target.result;
                            this.instagramMediaError = false;
                        };
                        reader.readAsDataURL(file);
                    }
                },

                removeImage() {
                    this.imagePreview = null;
                    document.querySelector('input[name="media"]').value = '';
                },

                previewVideo(event) {
                    const file = event.target.files[0];
                    if (file) {
                        this.videoFileName = file.name;
                        this.videoPreview = URL.createObjectURL(file);
                        this.youtubeVideoError = false;
                        this.instagramMediaError = false;
                    }
                },

                removeVideo() {
                    if (this.videoPreview) {
                        URL.revokeObjectURL(this.videoPreview);
                    }
                    this.videoPreview = null;
                    this.videoFileName = '';
                    document.querySelector('input[name="video"]').value = '';
                }
            }
        }
    </script>
</x-layouts.app>
