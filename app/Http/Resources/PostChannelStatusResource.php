<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PostChannelStatusResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'channel_id' => $this->social_account_id,
            'platform' => $this->socialAccount->platform,
            'name' => $this->socialAccount->platform_name,
            'status' => $this->status,
            'platform_post_id' => $this->platform_post_id,
            'permalink' => $this->permalink,
            'error' => $this->error_message,
            'warning' => $this->warning_message,
            'published_at' => $this->published_at?->toIso8601String(),
        ];
    }
}
