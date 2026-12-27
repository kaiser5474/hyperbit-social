<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PostResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'content' => $this->content,
            'first_comment' => $this->first_comment,
            'is_ai_generated' => (bool) $this->is_ai_generated,
            'media_url' => $this->getPublicMediaUrl(),
            'video_url' => $this->getPublicVideoUrl(),
            'youtube_title' => $this->youtube_title,
            'youtube_privacy' => $this->youtube_privacy,
            'youtube_tags' => $this->youtube_tags,
            'youtube_made_for_kids' => $this->getYouTubeMadeForKidsOverride(),
            'thumbnail_url' => $this->getPublicYouTubeThumbnailUrl(),
            'status' => $this->status,
            'scheduled_at' => $this->scheduled_at?->toIso8601String(),
            'published_at' => $this->published_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
            'channels' => PostChannelStatusResource::collection($this->whenLoaded('postChannels')),
        ];
    }
}
