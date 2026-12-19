<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListApiCommentsRequest;
use App\Http\Requests\StoreApiCommentRequest;
use App\Http\Resources\CommentResource;
use App\Models\Post;
use App\Models\PostChannel;
use App\Models\SocialAccount;
use App\Services\Meta\CommentService;
use App\Services\Meta\MetaApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class CommentController extends Controller
{
    public function __construct(
        protected CommentService $comments
    ) {}

    public function indexForPostChannel(
        ListApiCommentsRequest $request,
        int $postId,
        int $channelId
    ): JsonResponse {
        [$account, $platformPostId, $error] = $this->resolvePublishedPostChannel(
            $request,
            $postId,
            $channelId
        );

        if ($error !== null) {
            return $error;
        }

        return $this->listComments($account, $platformPostId, $request->commentOptions());
    }

    public function storeForPostChannel(
        StoreApiCommentRequest $request,
        int $postId,
        int $channelId
    ): JsonResponse {
        [$account, $platformPostId, $error] = $this->resolvePublishedPostChannel(
            $request,
            $postId,
            $channelId
        );

        if ($error !== null) {
            return $error;
        }

        return $this->createComment($account, $platformPostId, $request->validated('message'));
    }

    public function replyForPostChannel(
        StoreApiCommentRequest $request,
        int $postId,
        int $channelId,
        string $commentId
    ): JsonResponse {
        [$account, , $error] = $this->resolvePublishedPostChannel(
            $request,
            $postId,
            $channelId
        );

        if ($error !== null) {
            return $error;
        }

        return $this->replyToComment($account, $commentId, $request->validated('message'));
    }

    public function indexForChannelPost(
        ListApiCommentsRequest $request,
        int $channelId,
        string $platformPostId
    ): JsonResponse {
        [$account, $error] = $this->resolveOwnedCommentChannel($request, $channelId);

        if ($error !== null) {
            return $error;
        }

        return $this->listComments($account, $platformPostId, $request->commentOptions());
    }

    public function storeForChannelPost(
        StoreApiCommentRequest $request,
        int $channelId,
        string $platformPostId
    ): JsonResponse {
        [$account, $error] = $this->resolveOwnedCommentChannel($request, $channelId);

        if ($error !== null) {
            return $error;
        }

        return $this->createComment($account, $platformPostId, $request->validated('message'));
    }

    public function replyForChannel(
        StoreApiCommentRequest $request,
        int $channelId,
        string $commentId
    ): JsonResponse {
        [$account, $error] = $this->resolveOwnedCommentChannel($request, $channelId);

        if ($error !== null) {
            return $error;
        }

        return $this->replyToComment($account, $commentId, $request->validated('message'));
    }

    /**
     * @param  array{limit?: int, after?: string, before?: string, include_replies?: bool}  $options
     */
    protected function listComments(SocialAccount $account, string $platformPostId, array $options): JsonResponse
    {
        try {
            $result = $this->comments->listComments($account, $platformPostId, $options);

            return response()->json([
                'data' => CommentResource::collection(collect($result['data']))->resolve(),
                'meta' => $result['meta'],
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (MetaApiException $e) {
            return $this->metaErrorResponse($e);
        }
    }

    protected function createComment(SocialAccount $account, string $platformPostId, string $message): JsonResponse
    {
        try {
            $comment = $this->comments->createComment($account, $platformPostId, $message);

            return response()->json([
                'message' => __('Comment posted successfully.'),
                'data' => (new CommentResource($comment))->resolve(),
            ], 201);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (MetaApiException $e) {
            return $this->metaErrorResponse($e);
        }
    }

    protected function replyToComment(SocialAccount $account, string $commentId, string $message): JsonResponse
    {
        try {
            $comment = $this->comments->replyToComment($account, $commentId, $message);

            return response()->json([
                'message' => __('Reply posted successfully.'),
                'data' => (new CommentResource($comment))->resolve(),
            ], 201);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (MetaApiException $e) {
            return $this->metaErrorResponse($e);
        }
    }

    /**
     * @return array{0: ?SocialAccount, 1: ?string, 2: ?JsonResponse}
     */
    protected function resolvePublishedPostChannel(Request $request, int $postId, int $channelId): array
    {
        $post = Post::where('user_id', $request->user()->id)->find($postId);

        if (! $post) {
            return [null, null, response()->json(['message' => 'Post not found.'], 404)];
        }

        $postChannel = PostChannel::query()
            ->where('post_id', $post->id)
            ->where('social_account_id', $channelId)
            ->with('socialAccount')
            ->first();

        if (! $postChannel || ! $postChannel->socialAccount) {
            return [null, null, response()->json(['message' => 'Channel not found on this post.'], 404)];
        }

        $account = $postChannel->socialAccount;

        if ($account->user_id !== $request->user()->id) {
            return [null, null, response()->json(['message' => 'Channel not found.'], 404)];
        }

        if (! $this->comments->supportsComments($account)) {
            return [null, null, response()->json([
                'message' => 'Comments are only supported for Facebook Pages and Instagram Business accounts.',
            ], 422)];
        }

        if (! $postChannel->isPublished() || ! filled($postChannel->platform_post_id)) {
            return [null, null, response()->json([
                'message' => 'Comments are only available for published posts with a platform post ID.',
            ], 422)];
        }

        return [$account, $postChannel->platform_post_id, null];
    }

    /**
     * @return array{0: ?SocialAccount, 1: ?JsonResponse}
     */
    protected function resolveOwnedCommentChannel(Request $request, int $channelId): array
    {
        $account = SocialAccount::query()
            ->where('user_id', $request->user()->id)
            ->where('id', $channelId)
            ->where('is_active', true)
            ->first();

        if (! $account) {
            return [null, response()->json(['message' => 'Channel not found.'], 404)];
        }

        if (! $this->comments->supportsComments($account)) {
            return [null, response()->json([
                'message' => 'Comments are only supported for Facebook Pages and Instagram Business accounts.',
            ], 422)];
        }

        return [$account, null];
    }

    protected function metaErrorResponse(MetaApiException $e): JsonResponse
    {
        $status = $e->suggestedHttpStatus();

        return response()->json([
            'message' => $e->getUserFriendlyMessage(),
            'error' => [
                'code' => $e->getCode(),
                'type' => $e->getErrorType(),
                'subcode' => $e->getErrorSubcode(),
                'detail' => $e->getMetaDetail(),
            ],
        ], $status);
    }
}
