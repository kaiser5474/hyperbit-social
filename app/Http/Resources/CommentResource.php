<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CommentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $comment = is_array($this->resource) ? $this->resource : [];

        return [
            'id' => $comment['id'] ?? null,
            'message' => $comment['message'] ?? null,
            'author' => $comment['author'] ?? null,
            'created_at' => $comment['created_at'] ?? null,
            'like_count' => $comment['like_count'] ?? null,
            'reply_count' => $comment['reply_count'] ?? 0,
            'platform' => $comment['platform'] ?? null,
            'parent_id' => $comment['parent_id'] ?? null,
            'replies' => isset($comment['replies']) && is_array($comment['replies'])
                ? array_map(fn (array $reply) => (new self($reply))->resolve(), $comment['replies'])
                : [],
            'raw' => $comment['raw'] ?? null,
        ];
    }
}
