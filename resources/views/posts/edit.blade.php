<x-layouts.app :title="__('Edit Post')">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="mb-8">
            <a href="{{ route('posts.show', $post) }}" class="text-indigo-600 hover:text-indigo-500 text-sm">
                ← {{ __('Back to Post') }}
            </a>
            <h1 class="text-2xl font-bold text-gray-900 mt-2">{{ __('Edit Post') }}</h1>
        </div>

        <form action="{{ route('posts.update', $post) }}" method="POST" enctype="multipart/form-data" x-data="postComposer()" @submit="validateChannels($event)">
            @csrf
            @method('PUT')

            <div class="bg-white rounded-xl border border-gray-200 p-6 mb-6">
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('Content') }}</label>
                <textarea
                    name="content"
                    rows="6"
                    x-model="content"
                    class="w-full rounded-lg border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 px-3 py-2"
                    required
                >{{ old('content', $post->content) }}</textarea>
                <div class="mt-2 text-sm text-gray-500">
                    <span x-text="content.length"></span>/63,206
                </div>
                @error('content')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="bg-white rounded-xl border p-6 mb-6" :class="instagramMediaError ? 'border-red-400' : 'border-gray-200'" x-ref="mediaSection">
                <label class="block text-sm font-medium text-gray-700 mb-2">
                    {{ __('Image') }}
                    <span x-show="needsMediaForInstagram" x-cloak class="text-red-500">*</span>
                </label>

                @if($post->hasMedia())
                    <div class="mb-4" x-show="!removeMedia && !newImagePreview">
                        <img src="{{ $post->getPublicMediaUrl() }}" alt="" class="max-h-64 rounded-lg">
                        <label class="flex items-center mt-2" :class="hasInstagramSelected && !willHaveVideo ? 'opacity-50 pointer-events-none' : ''">
                            <input type="checkbox" name="remove_media" value="1" class="w-4 h-4 rounded border-gray-300 text-red-600 focus:ring-red-500" x-model="removeMedia" :disabled="hasInstagramSelected && !willHaveVideo && !newImagePreview">
                            <span class="ml-2 text-sm text-red-600">{{ __('Remove current image') }}</span>
                            <span x-show="hasInstagramSelected && !willHaveVideo" x-cloak class="ml-2 text-xs text-gray-500">({{ __('Disabled: Instagram requires an image or video') }})</span>
                        </label>
                    </div>
                @endif

                <div x-show="newImagePreview" class="relative mb-4">
                    <img :src="newImagePreview" class="max-h-64 rounded-lg mx-auto">
                    <button type="button" @click="removeNewImage" class="absolute top-2 right-2 bg-red-500 text-white rounded-full p-1 hover:bg-red-600">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <div class="mt-1 flex justify-center px-6 pt-5 pb-6 border-2 border-dashed rounded-lg" :class="instagramMediaError ? 'border-red-300 bg-red-50' : 'border-gray-300'" x-show="!newImagePreview">
                    <div class="space-y-1 text-center">
                        <div class="flex text-sm text-gray-600">
                            <label class="relative cursor-pointer bg-white rounded-md font-medium text-indigo-600 hover:text-indigo-500">
                                <span>{{ $post->hasMedia() ? __('Replace image') : __('Upload an image') }}</span>
                                <input type="file" name="media" class="sr-only" accept="image/jpeg,image/png,image/gif" @change="previewNewImage">
                            </label>
                        </div>
                        <p class="text-xs text-gray-500">{{ __('PNG, JPG, GIF up to 10MB') }}</p>
                    </div>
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

                @if($post->hasVideo())
                    <div class="mb-4" x-show="!removeVideo && !newVideoPreview">
                        <video src="{{ $post->getPublicVideoUrl() }}" class="max-h-64 rounded-lg" controls></video>
                        <label class="flex items-center mt-2" :class="(hasYouTubeSelected || (hasInstagramSelected && !willHaveImage)) ? 'opacity-50 pointer-events-none' : ''">
                            <input type="checkbox" name="remove_video" value="1" class="w-4 h-4 rounded border-gray-300 text-red-600 focus:ring-red-500" x-model="removeVideo" :disabled="(hasYouTubeSelected || (hasInstagramSelected && !willHaveImage)) && !newVideoPreview">
                            <span class="ml-2 text-sm text-red-600">{{ __('Remove current video') }}</span>
                        </label>
                    </div>
                @endif

                <div x-show="newVideoPreview" class="relative mb-4">
                    <video :src="newVideoPreview" class="max-h-64 rounded-lg mx-auto" controls></video>
                    <button type="button" @click="removeNewVideo" class="absolute top-2 right-2 bg-red-500 text-white rounded-full p-1 hover:bg-red-600">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <div class="mt-1 flex justify-center px-6 pt-5 pb-6 border-2 border-dashed rounded-lg" :class="youtubeVideoError ? 'border-red-300 bg-red-50' : 'border-gray-300'" x-show="!newVideoPreview">
                    <div class="space-y-1 text-center">
                        <div class="flex text-sm text-gray-600 justify-center">
                            <label class="relative cursor-pointer bg-white rounded-md font-medium text-indigo-600 hover:text-indigo-500">
                                <span>{{ $post->hasVideo() ? __('Replace video') : __('Upload a video') }}</span>
                                <input type="file" name="video" class="sr-only" accept="video/mp4,video/quicktime,video/webm,video/x-msvideo,video/x-matroska" @change="previewNewVideo">
                            </label>
                        </div>
                        <p class="text-xs text-gray-500">{{ __('MP4, MOV, WebM up to 100MB') }}</p>
                    </div>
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
                        <input type="text" name="youtube_title" maxlength="100" value="{{ old('youtube_title', $post->youtube_title) }}"
                               class="w-full rounded-lg border-gray-300 focus:border-indigo-500 focus:ring-indigo-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('Privacy') }}</label>
                        <select name="youtube_privacy" class="rounded-lg border-gray-300 focus:border-indigo-500 focus:ring-indigo-500">
                            @foreach(['public', 'unlisted', 'private'] as $privacy)
                                <option value="{{ $privacy }}" {{ old('youtube_privacy', $post->youtube_privacy ?? 'public') === $privacy ? 'selected' : '' }}>{{ __(ucfirst($privacy)) }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-amber-700">{{ __('Videos from unverified Google API projects are forced to private until Google completes the API audit.') }}</p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('Tags (optional)') }}</label>
                        <input type="text" name="youtube_tags" value="{{ old('youtube_tags', is_array($post->youtube_tags) ? implode(', ', $post->youtube_tags) : '') }}"
                               class="w-full rounded-lg border-gray-300 focus:border-indigo-500 focus:ring-indigo-500"
                               placeholder="{{ __('comma,separated,tags') }}">
                    </div>
                    @php
                        $madeForKidsOld = old('youtube_made_for_kids', $post->getYouTubeMadeForKidsOverride() === null ? '' : ($post->getYouTubeMadeForKidsOverride() ? '1' : '0'));
                    @endphp
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('Made for kids') }}</label>
                        <select name="youtube_made_for_kids" class="rounded-lg border-gray-300 focus:border-indigo-500 focus:ring-indigo-500">
                            <option value="" {{ $madeForKidsOld === '' ? 'selected' : '' }}>{{ __('Use channel default') }}</option>
                            <option value="1" {{ $madeForKidsOld === '1' ? 'selected' : '' }}>{{ __('Yes') }}</option>
                            <option value="0" {{ $madeForKidsOld === '0' ? 'selected' : '' }}>{{ __('No') }}</option>
                        </select>
                        <p class="mt-1 text-xs text-gray-500">{{ __('Leave as channel default for children’s channels, or override per post.') }}</p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('Custom thumbnail (optional)') }}</label>
                        @if($post->hasYouTubeThumbnail())
                            <div class="mb-3 flex items-start gap-3">
                                <img src="{{ $post->getPublicYouTubeThumbnailUrl() }}" alt="{{ __('Current thumbnail') }}" class="h-20 w-auto rounded border border-gray-200">
                                <label class="inline-flex items-center gap-2 text-sm text-gray-600">
                                    <input type="checkbox" name="remove_thumbnail" value="1" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                    {{ __('Remove current thumbnail') }}
                                </label>
                            </div>
                        @endif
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
                    <input type="checkbox" name="is_ai_generated" value="1" @checked(old('is_ai_generated', $post->is_ai_generated))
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
                >{{ old('first_comment', $post->first_comment) }}</textarea>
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

            @if($post->isScheduled())
                <div class="bg-white rounded-xl border border-gray-200 p-6 mb-6">
                    <label class="block text-sm font-medium text-gray-700 mb-4">{{ __('Schedule') }}</label>
                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm text-gray-600 mb-1">{{ __('Date and Time') }}</label>
                            <input type="datetime-local" name="scheduled_at" value="{{ old('scheduled_at', $post->getScheduledAtInUserTimezone()) }}" class="rounded-lg border-gray-300 focus:border-indigo-500 focus:ring-indigo-500">
                        </div>
                        <div>
                            <label class="block text-sm text-gray-600 mb-1">{{ __('Timezone') }}</label>
                            <select name="timezone" class="rounded-lg border-gray-300 focus:border-indigo-500 focus:ring-indigo-500">
                                @foreach(['America/New_York' => 'Eastern Time', 'America/Chicago' => 'Central Time', 'America/Denver' => 'Mountain Time', 'America/Los_Angeles' => 'Pacific Time', 'America/Mexico_City' => 'Mexico City', 'Europe/Madrid' => 'Madrid', 'UTC' => 'UTC'] as $tz => $label)
                                    <option value="{{ $tz }}" {{ old('timezone', $post->timezone) === $tz ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
            @endif

            <div class="flex items-center justify-end space-x-4">
                <a href="{{ route('posts.show', $post) }}" class="px-4 py-2 text-gray-700 font-medium hover:text-gray-900">
                    {{ __('Cancel') }}
                </a>
                <button type="submit" class="px-6 py-2 bg-indigo-600 text-white font-medium rounded-lg hover:bg-indigo-700 transition">
                    {{ __('Update Post') }}
                </button>
            </div>
        </form>
    </div>

    <script>
        function postComposer() {
            const instagramChannelIds = @json($accounts->filter(fn($a) => $a->isInstagram())->pluck('id')->values()->all());
            const youtubeChannelIds = @json($accounts->filter(fn($a) => $a->isYouTube())->pluck('id')->values()->all());
            const facebookChannelIds = @json($accounts->filter(fn($a) => $a->isFacebookPage())->pluck('id')->values()->all());
            const hasExistingMediaInitial = @json($post->hasMedia());
            const hasExistingVideoInitial = @json($post->hasVideo());

            return {
                content: @json(old('content', $post->content)),
                removeMedia: false,
                removeVideo: false,
                newImagePreview: null,
                newVideoPreview: null,
                selectedChannels: @json(array_values(array_map('intval', (array) old('channels', $selectedChannels)))),
                channelError: @json($errors->has('channels')),
                instagramMediaError: @json($errors->has('media') && str_contains($errors->first('media') ?? '', 'Instagram')),
                youtubeVideoError: @json($errors->has('video') && str_contains($errors->first('video') ?? '', 'YouTube')),
                hasExistingImage: hasExistingMediaInitial,
                hasExistingVideo: hasExistingVideoInitial,

                get hasFacebookSelected() {
                    return this.selectedChannels.some(id => facebookChannelIds.includes(id));
                },

                get hasInstagramSelected() {
                    return this.selectedChannels.some(id => instagramChannelIds.includes(id));
                },

                get hasYouTubeSelected() {
                    return this.selectedChannels.some(id => youtubeChannelIds.includes(id));
                },

                get willHaveImage() {
                    if (this.newImagePreview) return true;
                    if (this.hasExistingImage && !this.removeMedia) return true;
                    return false;
                },

                get willHaveVideo() {
                    if (this.newVideoPreview) return true;
                    if (this.hasExistingVideo && !this.removeVideo) return true;
                    return false;
                },

                get needsMediaForInstagram() {
                    return this.hasInstagramSelected && !this.willHaveImage && !this.willHaveVideo;
                },

                get needsVideoForYouTube() {
                    return this.hasYouTubeSelected && !this.willHaveVideo;
                },

                handleChannelChange() {
                    this.channelError = this.selectedChannels.length === 0;
                    if (!this.needsMediaForInstagram) {
                        this.instagramMediaError = false;
                    }
                    if (!this.needsVideoForYouTube) {
                        this.youtubeVideoError = false;
                    }
                    if (this.hasInstagramSelected && this.removeMedia && !this.newImagePreview && !this.willHaveVideo) {
                        this.removeMedia = false;
                    }
                    if ((this.hasYouTubeSelected || (this.hasInstagramSelected && !this.willHaveImage)) && this.removeVideo && !this.newVideoPreview) {
                        this.removeVideo = false;
                    }
                },

                previewNewImage(event) {
                    const file = event.target.files[0];
                    if (file) {
                        const reader = new FileReader();
                        reader.onload = (e) => {
                            this.newImagePreview = e.target.result;
                            this.removeMedia = false;
                            this.instagramMediaError = false;
                        };
                        reader.readAsDataURL(file);
                    }
                },

                removeNewImage() {
                    this.newImagePreview = null;
                    document.querySelector('input[name="media"]').value = '';
                },

                previewNewVideo(event) {
                    const file = event.target.files[0];
                    if (file) {
                        this.newVideoPreview = URL.createObjectURL(file);
                        this.removeVideo = false;
                        this.youtubeVideoError = false;
                        this.instagramMediaError = false;
                    }
                },

                removeNewVideo() {
                    if (this.newVideoPreview) {
                        URL.revokeObjectURL(this.newVideoPreview);
                    }
                    this.newVideoPreview = null;
                    document.querySelector('input[name="video"]').value = '';
                },

                validateChannels(event) {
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
                }
            }
        }
    </script>
</x-layouts.app>
