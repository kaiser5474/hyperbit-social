<?php

namespace App\Http\Resources;

use App\Models\SocialAccount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ChannelResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'platform' => $this->platform,
            'name' => $this->platform_name,
            'username' => $this->platform_username,
            'youtube_made_for_kids' => $this->when(
                $this->platform === SocialAccount::PLATFORM_YOUTUBE,
                (bool) $this->youtube_made_for_kids
            ),
        ];
    }
}
