<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Deploy\DeployState;
use Illuminate\Http\JsonResponse;

class VersionController extends Controller
{
    /**
     * Which commit is on disk and whether deploy:post-pull has finished it.
     */
    public function __invoke(DeployState $state): JsonResponse
    {
        $commit = $state->currentCommit();
        $last = $state->lastApplied();

        return response()->json([
            'data' => [
                'commit' => $commit,
                'post_pull' => [
                    'up_to_date' => ($last['fingerprint'] ?? null) === $state->fingerprint(),
                    'commit' => $last['commit'] ?? null,
                    'applied_at' => $last['applied_at'] ?? null,
                    'steps' => $last['steps'] ?? [],
                    'composer_lock_changed' => $last['composer_lock_changed'] ?? false,
                ],
            ],
        ]);
    }
}
