<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\PostChannel;
use App\Models\SocialAccount;
use App\Services\Meta\CommentService;
use App\Services\Meta\MetaApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class PostCommentController extends Controller
{
    public function __construct(
        protected CommentService $comments
    ) {}

    public function index(Request $request, Post $post, SocialAccount $account): JsonResponse
    {
        $this->authorize('view', $post);

        [$postChannel, $error] = $this->resolvePublishedChannel($post, $account);

        if ($error !== null) {
            return $error;
        }

        $options = [
            'limit' => min(100, max(1, (int) $request->input('limit', 25))),
            'include_replies' => $request->boolean('include_replies', true),
        ];

        if ($request->filled('after')) {
            $options['after'] = (string) $request->input('after');
        }

        try {
            $result = $this->comments->listComments($account, $postChannel->platform_post_id, $options);

            return response()->json($result);
        } catch (MetaApiException $e) {
            return response()->json([
                'message' => $e->getUserFriendlyMessage(),
                'error' => [
                    'code' => $e->getCode(),
                    'detail' => $e->getMetaDetail(),
                ],
            ], $e->suggestedHttpStatus());
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function store(Request $request, Post $post, SocialAccount $account): JsonResponse
    {
        $this->authorize('view', $post);

        [$postChannel, $error] = $this->resolvePublishedChannel($post, $account);

        if ($error !== null) {
            return $error;
        }

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:8000'],
        ]);

        try {
            $comment = $this->comments->createComment(
                $account,
                $postChannel->platform_post_id,
                $validated['message']
            );

            return response()->json([
                'message' => __('Comment posted successfully.'),
                'data' => $comment,
            ], 201);
        } catch (MetaApiException $e) {
            return response()->json([
                'message' => $e->getUserFriendlyMessage(),
                'error' => [
                    'code' => $e->getCode(),
                    'detail' => $e->getMetaDetail(),
                ],
            ], $e->suggestedHttpStatus());
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function reply(Request $request, Post $post, SocialAccount $account, string $commentId): JsonResponse
    {
        $this->authorize('view', $post);

        [, $error] = $this->resolvePublishedChannel($post, $account);

        if ($error !== null) {
            return $error;
        }

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:8000'],
        ]);

        try {
            $comment = $this->comments->replyToComment($account, $commentId, $validated['message']);

            return response()->json([
                'message' => __('Reply posted successfully.'),
                'data' => $comment,
            ], 201);
        } catch (MetaApiException $e) {
            return response()->json([
                'message' => $e->getUserFriendlyMessage(),
                'error' => [
                    'code' => $e->getCode(),
                    'detail' => $e->getMetaDetail(),
                ],
            ], $e->suggestedHttpStatus());
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /**
     * @return array{0: ?PostChannel, 1: ?JsonResponse}
     */
    protected function resolvePublishedChannel(Post $post, SocialAccount $account): array
    {
        if ($account->user_id !== $post->user_id) {
            return [null, response()->json(['message' => __('Channel not found on this post.')], 404)];
        }

        if (! $this->comments->supportsComments($account)) {
            return [null, response()->json([
                'message' => __('Comments are only supported for Facebook Pages and Instagram Business accounts.'),
            ], 422)];
        }

        $postChannel = PostChannel::query()
            ->where('post_id', $post->id)
            ->where('social_account_id', $account->id)
            ->first();

        if (! $postChannel) {
            return [null, response()->json(['message' => __('Channel not found on this post.')], 404)];
        }

        if (! $postChannel->isPublished() || ! filled($postChannel->platform_post_id)) {
            return [null, response()->json([
                'message' => __('Comments are only available for published posts with a platform post ID.'),
            ], 422)];
        }

        return [$postChannel, null];
    }
}
