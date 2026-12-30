<?php

namespace App\Services\Google;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class YouTubeClient
{
    protected const CHUNK_SIZE = 256 * 1024 * 8; // 2MB chunks (multiple of 256KB)

    protected function client(): PendingRequest
    {
        return Http::timeout(120)
            ->connectTimeout(15)
            ->retry(
                times: 1,
                sleepMilliseconds: 200,
                when: function (?\Throwable $exception): bool {
                    if ($exception === null) {
                        return false;
                    }

                    if ($exception instanceof ConnectionException) {
                        return true;
                    }

                    if ($exception instanceof RequestException) {
                        return $exception->response->serverError();
                    }

                    return false;
                },
                throw: false,
            );
    }

    /**
     * Upload a video via the YouTube resumable upload protocol.
     *
     * @param  array{title: string, description: string, privacyStatus: string, tags?: array<string>, selfDeclaredMadeForKids?: bool, containsSyntheticMedia?: bool}  $metadata
     * @return array{id: string, ...}
     *
     * @throws GoogleApiException
     */
    public function uploadVideo(string $accessToken, string $filePath, array $metadata, string $mimeType = 'video/*'): array
    {
        if (! is_readable($filePath)) {
            throw new GoogleApiException('Video file is not readable.', 400);
        }

        $fileSize = filesize($filePath);
        if ($fileSize === false || $fileSize === 0) {
            throw new GoogleApiException('Video file is empty or unreadable.', 400);
        }

        $sessionUrl = $this->initiateResumableUpload($accessToken, $metadata, $mimeType, $fileSize);

        return $this->uploadFileChunks($accessToken, $sessionUrl, $filePath, $fileSize, $mimeType);
    }

    /**
     * Set a custom thumbnail via thumbnails.set (requires youtube.upload scope).
     *
     * @throws GoogleApiException
     */
    public function setThumbnail(
        string $accessToken,
        string $videoId,
        string $filePath,
        string $mimeType = 'image/jpeg'
    ): array {
        if (! is_readable($filePath)) {
            throw new GoogleApiException('Thumbnail file is not readable.', 400);
        }

        $contents = file_get_contents($filePath);
        if ($contents === false || $contents === '') {
            throw new GoogleApiException('Thumbnail file is empty or unreadable.', 400);
        }

        $response = $this->client()
            ->withToken($accessToken)
            ->withHeaders([
                'Content-Type' => $mimeType,
                'Content-Length' => (string) strlen($contents),
            ])
            ->withBody($contents, $mimeType)
            ->post(
                config('google.upload_url_thumbnails').'?videoId='.urlencode($videoId).'&uploadType=media'
            );

        return $this->handleApiResponse($response, 'setThumbnail');
    }

    /**
     * @param  array{title: string, description: string, privacyStatus: string, tags?: array<string>, selfDeclaredMadeForKids?: bool, containsSyntheticMedia?: bool}  $metadata
     */
    protected function initiateResumableUpload(
        string $accessToken,
        array $metadata,
        string $mimeType,
        int $fileSize
    ): string {
        $snippet = [
            'title' => $metadata['title'],
            'description' => $metadata['description'] ?? '',
        ];

        if (! empty($metadata['tags']) && is_array($metadata['tags'])) {
            $snippet['tags'] = array_values(array_filter($metadata['tags']));
        }

        $body = [
            'snippet' => $snippet,
            'status' => [
                'privacyStatus' => $metadata['privacyStatus'] ?? 'public',
                'selfDeclaredMadeForKids' => (bool) ($metadata['selfDeclaredMadeForKids'] ?? false),
            ],
        ];

        if (! empty($metadata['containsSyntheticMedia'])) {
            $body['status']['containsSyntheticMedia'] = true;
        }

        $response = $this->client()
            ->withToken($accessToken)
            ->withHeaders([
                'Content-Type' => 'application/json; charset=UTF-8',
                'X-Upload-Content-Type' => $mimeType,
                'X-Upload-Content-Length' => (string) $fileSize,
            ])
            ->post(config('google.upload_url').'?uploadType=resumable&part=snippet,status', $body);

        if ($response->failed()) {
            $this->throwFromResponse($response, 'initiateResumableUpload');
        }

        $location = $response->header('Location');

        if (! is_string($location) || $location === '') {
            throw new GoogleApiException(
                'YouTube did not return a resumable upload session URL.',
                500
            );
        }

        return $location;
    }

    protected function uploadFileChunks(
        string $accessToken,
        string $sessionUrl,
        string $filePath,
        int $fileSize,
        string $mimeType
    ): array {
        $handle = fopen($filePath, 'rb');

        if ($handle === false) {
            throw new GoogleApiException('Could not open video file for upload.', 400);
        }

        try {
            $offset = 0;

            while ($offset < $fileSize) {
                $remaining = $fileSize - $offset;
                $chunkSize = min(self::CHUNK_SIZE, $remaining);
                $chunk = fread($handle, $chunkSize);

                if ($chunk === false) {
                    throw new GoogleApiException('Failed reading video file during upload.', 500);
                }

                $actualSize = strlen($chunk);
                $end = $offset + $actualSize - 1;

                $response = $this->client()
                    ->withToken($accessToken)
                    ->withHeaders([
                        'Content-Type' => $mimeType,
                        'Content-Length' => (string) $actualSize,
                        'Content-Range' => "bytes {$offset}-{$end}/{$fileSize}",
                    ])
                    ->withBody($chunk, $mimeType)
                    ->put($sessionUrl);

                $status = $response->status();

                // 308 Resume Incomplete — continue with next chunk
                if ($status === 308) {
                    $range = $response->header('Range');
                    if (is_string($range) && preg_match('/bytes=0-(\d+)/', $range, $matches)) {
                        $offset = (int) $matches[1] + 1;
                    } else {
                        $offset += $actualSize;
                    }

                    continue;
                }

                if ($response->successful()) {
                    $data = $response->json();

                    return is_array($data) ? $data : [];
                }

                $this->throwFromResponse($response, 'uploadFileChunks');
            }
        } finally {
            fclose($handle);
        }

        throw new GoogleApiException('YouTube upload completed without a video response.', 500);
    }

    public function getVideoPermalink(string $videoId, ?bool $isShort = null): string
    {
        if ($isShort === true) {
            return 'https://www.youtube.com/shorts/'.$videoId;
        }

        return 'https://www.youtube.com/watch?v='.$videoId;
    }

    /**
     * Fetch video details to determine if it's a Short (optional enrichment).
     */
    public function getVideo(string $accessToken, string $videoId): array
    {
        $response = $this->client()
            ->withToken($accessToken)
            ->get(config('google.api_url').'/videos', [
                'part' => 'snippet,status,contentDetails',
                'id' => $videoId,
            ]);

        return $this->handleApiResponse($response, 'getVideo');
    }

    /**
     * Processing status of an uploaded video: processing, succeeded,
     * failed or terminated. Null when YouTube returns no such video.
     *
     * thumbnails.set on a Short must only be called once this is
     * 'succeeded'; earlier calls return 200 but are silently ignored.
     *
     * @throws GoogleApiException
     */
    public function getProcessingStatus(string $accessToken, string $videoId): ?string
    {
        $response = $this->client()
            ->withToken($accessToken)
            ->get(config('google.api_url').'/videos', [
                'part' => 'processingDetails',
                'id' => $videoId,
            ]);

        $data = $this->handleApiResponse($response, 'getProcessingStatus');
        $status = $data['items'][0]['processingDetails']['processingStatus'] ?? null;

        return is_string($status) && $status !== '' ? $status : null;
    }

    protected function handleApiResponse(Response $response, string $method): array
    {
        if ($response->failed() || isset($response->json()['error'])) {
            $this->throwFromResponse($response, $method);
        }

        $data = $response->json();

        return is_array($data) ? $data : [];
    }

    protected function throwFromResponse(Response $response, string $method): never
    {
        $data = $response->json();
        $data = is_array($data) ? $data : [];
        $error = is_array($data['error'] ?? null) ? $data['error'] : ['message' => 'Unknown error'];

        $reason = null;
        $status = $error['status'] ?? null;

        if (isset($error['errors'][0]['reason'])) {
            $reason = $error['errors'][0]['reason'];
        }

        Log::error("YouTube API Error [{$method}]", [
            'error' => $error,
            'status' => $response->status(),
        ]);

        throw new GoogleApiException(
            (string) ($error['message'] ?? 'Unknown error'),
            $response->status(),
            $reason,
            is_string($status) ? $status : null
        );
    }
}
