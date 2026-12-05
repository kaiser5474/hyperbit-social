<?php

namespace App\Services;

use App\Models\SocialAccount;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AvatarService
{
    protected string $disk = 'public';

    protected string $directory = 'avatars';

    public function downloadAndStore(string $url, SocialAccount $account): ?string
    {
        if (empty($url)) {
            return null;
        }

        try {
            $response = Http::timeout(10)->get($url);

            if (! $response->successful()) {
                Log::warning('Failed to download avatar', [
                    'url' => $url,
                    'account_id' => $account->id,
                    'status' => $response->status(),
                ]);

                return null;
            }

            $contentType = $response->header('Content-Type');
            $extension = $this->getExtensionFromContentType($contentType);

            $filename = $this->generateFilename($account, $extension);
            $path = $this->directory.'/'.$filename;

            $this->deleteOldAvatar($account);

            Storage::disk($this->disk)->put($path, $response->body());

            return $path;
        } catch (\Exception $e) {
            Log::warning('Exception downloading avatar', [
                'url' => $url,
                'account_id' => $account->id,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    protected function deleteOldAvatar(SocialAccount $account): void
    {
        if (! $account->local_avatar_path) {
            return;
        }

        if (Storage::disk($this->disk)->exists($account->local_avatar_path)) {
            Storage::disk($this->disk)->delete($account->local_avatar_path);
        }
    }

    protected function generateFilename(SocialAccount $account, string $extension): string
    {
        return sprintf(
            '%s_%s_%s.%s',
            $account->platform,
            $account->platform_id,
            Str::random(8),
            $extension
        );
    }

    protected function getExtensionFromContentType(?string $contentType): string
    {
        return match (true) {
            str_contains($contentType ?? '', 'png') => 'png',
            str_contains($contentType ?? '', 'gif') => 'gif',
            str_contains($contentType ?? '', 'webp') => 'webp',
            default => 'jpg',
        };
    }

    public function getAvatarUrl(SocialAccount $account): ?string
    {
        if ($account->local_avatar_path && Storage::disk($this->disk)->exists($account->local_avatar_path)) {
            return $this->getPublicUrl($account->local_avatar_path);
        }

        return $account->avatar_url;
    }

    protected function getPublicUrl(string $path): string
    {
        if (file_exists(public_path('storage'))) {
            return asset('storage/'.$path);
        }

        return route('avatars.show', ['path' => $path]);
    }
}
