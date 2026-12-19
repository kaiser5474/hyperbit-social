@php
    $account = $postChannel->socialAccount;
    $listUrl = route('posts.comments.index', [$post, $account]);
    $storeUrl = route('posts.comments.store', [$post, $account]);
    $replyUrlTemplate = route('posts.comments.reply', [$post, $account, '__COMMENT_ID__']);
@endphp

<div
    class="rounded-lg border border-gray-200 p-4"
    x-data="channelComments({
        listUrl: @js($listUrl),
        storeUrl: @js($storeUrl),
        replyUrlTemplate: @js($replyUrlTemplate),
        csrf: @js(csrf_token()),
    })"
    x-init="load()"
>
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-4">
        <div class="min-w-0">
            <p class="font-medium text-gray-900 truncate">{{ $account->platform_name }}</p>
            <p class="text-sm text-gray-500">{{ $account->getPlatformLabel() }}</p>
        </div>
        <button
            type="button"
            class="inline-flex items-center px-3 py-1.5 border border-gray-300 text-sm font-medium text-gray-700 rounded-lg hover:bg-gray-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
            @click="load()"
            :disabled="loading"
            :aria-busy="loading"
        >
            <span x-text="loading ? @js(__('Loading…')) : @js(__('Refresh comments'))"></span>
        </button>
    </div>

    <template x-if="error">
        <p class="mb-3 text-sm text-amber-800 bg-amber-50 border border-amber-100 rounded-lg px-3 py-2 break-words" x-text="error" role="alert"></p>
    </template>

    <div class="space-y-4 mb-4" aria-live="polite">
        <template x-if="!loading && !error && comments.length === 0">
            <p class="text-sm text-gray-500">{{ __('No comments yet.') }}</p>
        </template>

        <template x-for="comment in comments" :key="comment.id">
            <div class="border-t border-gray-100 pt-3">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-gray-900" x-text="authorLabel(comment)"></p>
                        <p class="text-sm text-gray-800 whitespace-pre-wrap break-words mt-1" x-text="comment.message"></p>
                        <p class="text-xs text-gray-500 mt-1">
                            <span x-text="comment.created_at || ''"></span>
                            <span x-show="comment.like_count != null"> · <span x-text="comment.like_count"></span> {{ __('likes') }}</span>
                        </p>
                    </div>
                    <button
                        type="button"
                        class="text-sm text-indigo-600 hover:text-indigo-500 shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 rounded"
                        @click="toggleReply(comment.id)"
                        x-text="replyingTo === comment.id ? @js(__('Cancel')) : @js(__('Reply'))"
                    ></button>
                </div>

                <template x-if="comment.replies && comment.replies.length">
                    <div class="mt-3 ml-4 space-y-2 border-l border-gray-200 pl-3">
                        <template x-for="reply in comment.replies" :key="reply.id">
                            <div>
                                <p class="text-sm font-medium text-gray-900" x-text="authorLabel(reply)"></p>
                                <p class="text-sm text-gray-800 whitespace-pre-wrap break-words" x-text="reply.message"></p>
                            </div>
                        </template>
                    </div>
                </template>

                <template x-if="replyingTo === comment.id">
                    <form class="mt-3 flex flex-col sm:flex-row gap-2" @submit.prevent="submitReply(comment.id)">
                        <label class="sr-only" :for="'reply-' + comment.id">{{ __('Reply') }}</label>
                        <input
                            type="text"
                            :id="'reply-' + comment.id"
                            class="flex-1 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-indigo-500 focus:ring-indigo-500"
                            x-model="replyMessage"
                            maxlength="8000"
                            required
                            :disabled="submitting"
                            placeholder="{{ __('Write a reply…') }}"
                        >
                        <button
                            type="submit"
                            class="inline-flex items-center justify-center px-3 py-2 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700 disabled:opacity-60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                            :disabled="submitting || !replyMessage.trim()"
                        >
                            {{ __('Send reply') }}
                        </button>
                    </form>
                </template>
            </div>
        </template>
    </div>

    <form class="flex flex-col sm:flex-row gap-2 border-t border-gray-100 pt-4" @submit.prevent="submitComment()">
        <label class="sr-only" for="new-comment-{{ $account->id }}">{{ __('New comment') }}</label>
        <input
            type="text"
            id="new-comment-{{ $account->id }}"
            class="flex-1 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-indigo-500 focus:ring-indigo-500"
            x-model="newMessage"
            maxlength="8000"
            required
            :disabled="submitting"
            placeholder="{{ __('Write a comment…') }}"
        >
        <button
            type="submit"
            class="inline-flex items-center justify-center px-3 py-2 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700 disabled:opacity-60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
            :disabled="submitting || !newMessage.trim()"
        >
            {{ __('Post comment') }}
        </button>
    </form>
</div>

@once
<script>
function channelComments(config) {
    return {
        listUrl: config.listUrl,
        storeUrl: config.storeUrl,
        replyUrlTemplate: config.replyUrlTemplate,
        csrf: config.csrf,
        comments: [],
        loading: false,
        submitting: false,
        error: null,
        newMessage: '',
        replyMessage: '',
        replyingTo: null,

        authorLabel(comment) {
            const author = comment && comment.author ? comment.author : null;
            if (!author) return '';
            if (author.name) return author.name;
            if (author.username) return '@' + author.username;
            return author.id || '';
        },

        async load() {
            this.loading = true;
            this.error = null;
            try {
                const response = await fetch(this.listUrl, {
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                });
                const payload = await response.json();
                if (!response.ok) {
                    this.error = payload.message || 'Failed to load comments.';
                    this.comments = [];
                    return;
                }
                this.comments = Array.isArray(payload.data) ? payload.data : [];
            } catch (e) {
                this.error = 'Failed to load comments.';
                this.comments = [];
            } finally {
                this.loading = false;
            }
        },

        toggleReply(commentId) {
            if (this.replyingTo === commentId) {
                this.replyingTo = null;
                this.replyMessage = '';
                return;
            }
            this.replyingTo = commentId;
            this.replyMessage = '';
        },

        async submitComment() {
            const message = this.newMessage.trim();
            if (!message || this.submitting) return;
            this.submitting = true;
            this.error = null;
            try {
                const response = await fetch(this.storeUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': this.csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({ message }),
                });
                const payload = await response.json();
                if (!response.ok) {
                    this.error = payload.message || 'Failed to post comment.';
                    return;
                }
                this.newMessage = '';
                await this.load();
            } catch (e) {
                this.error = 'Failed to post comment.';
            } finally {
                this.submitting = false;
            }
        },

        async submitReply(commentId) {
            const message = this.replyMessage.trim();
            if (!message || this.submitting) return;
            this.submitting = true;
            this.error = null;
            try {
                const url = this.replyUrlTemplate.replace('__COMMENT_ID__', encodeURIComponent(commentId));
                const response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': this.csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({ message }),
                });
                const payload = await response.json();
                if (!response.ok) {
                    this.error = payload.message || 'Failed to post reply.';
                    return;
                }
                this.replyingTo = null;
                this.replyMessage = '';
                await this.load();
            } catch (e) {
                this.error = 'Failed to post reply.';
            } finally {
                this.submitting = false;
            }
        },
    };
}
</script>
@endonce
