<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ChannelResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ChannelController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $channels = $request->user()
            ->activeSocialAccounts()
            ->orderBy('platform_name')
            ->get();

        return ChannelResource::collection($channels);
    }
}
