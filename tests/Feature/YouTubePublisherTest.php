<?php

namespace Tests\Feature;

use App\Models\PersonalAccessToken;
use App\Models\Post;
use App\Models\PostChannel;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Publishers\YouTubePublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class YouTubePublisherTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'google.client_id' => 'test-client-id',
            'google.client_secret' => 'test-client-secret',
            'google.redirect_uri' => 'https://social.hyperbitit.com/auth/google/callback',
        ]);
    }

    protected function createVideoOnDisk(): string
    {
        Storage::fake('public');
        $path = 'posts/videos/test-video.mp4';
        Storage::disk('public')->put($path, str_repeat('v', 1024));

        return $path;
    }

    public function test_publishes_video_to_youtube_with_permalink(): void
    {
        $videoPath = $this->createVideoOnDisk();

        Http::fake(function (Request $request) {
            $url = $request->url();

            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                return Http::response([
                    'access_token' => 'fresh-access-token',
                    'expires_in' => 3600,
                ]);
            }

            if (str_contains($url, 'upload/youtube/v3/videos') && $request->method() === 'POST') {
                return Http::response([], 200, [
                    'Location' => 'https://www.googleapis.com/upload/youtube/v3/videos?upload_id=session123',
                ]);
            }

            if (str_contains($url, 'upload_id=session123') && $request->method() === 'PUT') {
                return Http::response(['id' => 'yt_video_abc123']);
            }

            return Http::response(['error' => ['message' => 'Unexpected']], 500);
        });

        $user = User::factory()->create();
        $account = SocialAccount::factory()->youtube()->create([
            'user_id' => $user->id,
            'token_expires_at' => now()->subMinute(),
        ]);
        $post = Post::factory()->withVideo()->create([
            'user_id' => $user->id,
            'video_path' => $videoPath,
            'content' => "My Video Title\nDescription body",
        ]);
        $postChannel = PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
        ]);

        $publisher = app(YouTubePublisher::class);
        $result = $publisher->publish($postChannel);

        $this->assertTrue($result->success);
        $this->assertSame('yt_video_abc123', $result->platformPostId);
        $this->assertSame('https://www.youtube.com/watch?v=yt_video_abc123', $result->permalink);
    }

    public function test_publishes_video_with_multi_chunk_resumable_upload(): void
    {
        // Must exceed YouTubeClient::CHUNK_SIZE (2MB) so the first PUT returns 308.
        $chunkSize = 256 * 1024 * 8;
        Storage::fake('public');
        $videoPath = 'posts/videos/large-video.mp4';
        Storage::disk('public')->put($videoPath, str_repeat('v', $chunkSize + 1024));

        Http::fake([
            'www.googleapis.com/upload/youtube/v3/videos*' => Http::sequence()
                ->push([], 200, [
                    'Location' => 'https://www.googleapis.com/upload/youtube/v3/videos?upload_id=session-multi',
                ])
                ->push('', 308, [
                    'Range' => 'bytes=0-'.($chunkSize - 1),
                ])
                ->push(['id' => 'yt_multi_chunk_789'], 201),
        ]);

        $user = User::factory()->create();
        $account = SocialAccount::factory()->youtube()->create([
            'user_id' => $user->id,
            'token_expires_at' => now()->addHour(),
        ]);
        $post = Post::factory()->withVideo()->create([
            'user_id' => $user->id,
            'video_path' => $videoPath,
            'content' => "Chunked Upload Title\nDescription body",
        ]);
        $postChannel = PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
        ]);

        $publisher = app(YouTubePublisher::class);
        $result = $publisher->publish($postChannel);

        $this->assertTrue($result->success);
        $this->assertSame('yt_multi_chunk_789', $result->platformPostId);
        $this->assertSame('https://www.youtube.com/watch?v=yt_multi_chunk_789', $result->permalink);
    }

    public function test_fails_without_video(): void
    {
        $user = User::factory()->create();
        $account = SocialAccount::factory()->youtube()->create(['user_id' => $user->id]);
        $post = Post::factory()->create(['user_id' => $user->id]);
        $postChannel = PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
        ]);

        $publisher = app(YouTubePublisher::class);
        $result = $publisher->publish($postChannel);

        $this->assertFalse($result->success);
        $this->assertSame('VIDEO_REQUIRED', $result->errorCode);
    }

    public function test_handles_quota_exceeded(): void
    {
        $videoPath = $this->createVideoOnDisk();

        Http::fake([
            'www.googleapis.com/upload/youtube/v3/videos*' => Http::response([
                'error' => [
                    'code' => 403,
                    'message' => 'The request cannot be completed because you have exceeded your quota.',
                    'errors' => [
                        ['reason' => 'quotaExceeded', 'domain' => 'youtube.quota'],
                    ],
                ],
            ], 403),
        ]);

        $user = User::factory()->create();
        $account = SocialAccount::factory()->youtube()->create([
            'user_id' => $user->id,
            'token_expires_at' => now()->addHour(),
        ]);
        $post = Post::factory()->withVideo()->create([
            'user_id' => $user->id,
            'video_path' => $videoPath,
        ]);
        $postChannel = PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
        ]);

        $publisher = app(YouTubePublisher::class);
        $result = $publisher->publish($postChannel);

        $this->assertFalse($result->success);
        $this->assertSame('quotaExceeded', $result->errorCode);
        $this->assertStringContainsString('quota', strtolower($result->errorMessage));
    }

    public function test_handles_invalid_refresh_token(): void
    {
        $videoPath = $this->createVideoOnDisk();

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response([
                'error' => 'invalid_grant',
                'error_description' => 'Token has been expired or revoked.',
            ], 400),
        ]);

        $user = User::factory()->create();
        $account = SocialAccount::factory()->youtube()->create([
            'user_id' => $user->id,
            'token_expires_at' => now()->subMinute(),
        ]);
        $post = Post::factory()->withVideo()->create([
            'user_id' => $user->id,
            'video_path' => $videoPath,
        ]);
        $postChannel = PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
        ]);

        $publisher = app(YouTubePublisher::class);
        $result = $publisher->publish($postChannel);

        $this->assertFalse($result->success);
        $this->assertTrue(
            str_contains(strtolower($result->errorMessage), 'reconnect')
            || str_contains(strtolower($result->errorMessage), 'reconect')
        );
    }

    public function test_only_supports_youtube_accounts(): void
    {
        $ytAccount = SocialAccount::factory()->youtube()->make();
        $fbAccount = SocialAccount::factory()->facebookPage()->make();

        $publisher = app(YouTubePublisher::class);

        $this->assertTrue($publisher->supports($ytAccount));
        $this->assertFalse($publisher->supports($fbAccount));
    }

    public function test_store_requires_video_when_youtube_selected(): void
    {
        $user = User::factory()->create();
        $ytAccount = SocialAccount::factory()->youtube()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('posts.store'), [
            'content' => 'Test post without video',
            'channels' => [$ytAccount->id],
            'action' => 'schedule',
            'scheduled_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'timezone' => 'America/New_York',
        ]);

        $response->assertSessionHasErrors('video');
        $this->assertStringContainsString(
            'YouTube',
            session('errors')->first('video')
        );
    }

    public function test_store_allows_youtube_with_video(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $ytAccount = SocialAccount::factory()->youtube()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('posts.store'), [
            'content' => "My Title\nDescription",
            'channels' => [$ytAccount->id],
            'action' => 'schedule',
            'scheduled_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'timezone' => 'America/New_York',
            'video' => UploadedFile::fake()->create('clip.mp4', 1024, 'video/mp4'),
            'youtube_privacy' => 'unlisted',
            'youtube_tags' => 'one, two',
        ]);

        $response->assertSessionDoesntHaveErrors('video');
        $response->assertRedirect(route('posts.index'));

        $post = Post::where('user_id', $user->id)->first();
        $this->assertNotNull($post);
        $this->assertNotNull($post->video_path);
        $this->assertSame('unlisted', $post->youtube_privacy);
        $this->assertSame(['one', 'two'], $post->youtube_tags);
    }

    public function test_api_requires_video_for_youtube(): void
    {
        $user = User::factory()->create();
        $plainToken = PersonalAccessToken::generateToken();
        $user->apiTokens()->create([
            'name' => 'Test',
            'token' => PersonalAccessToken::hashToken($plainToken),
        ]);

        $ytAccount = SocialAccount::factory()->youtube()->create(['user_id' => $user->id]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$plainToken,
        ])->postJson('/api/v1/posts', [
            'content' => 'API post without video',
            'channel_ids' => [$ytAccount->id],
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['video']);
    }

    public function test_api_queues_youtube_publish_now(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $plainToken = PersonalAccessToken::generateToken();
        $user->apiTokens()->create([
            'name' => 'Test',
            'token' => PersonalAccessToken::hashToken($plainToken),
        ]);

        $ytAccount = SocialAccount::factory()->youtube()->create(['user_id' => $user->id]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$plainToken,
        ])->post('/api/v1/posts', [
            'content' => "Queued Title\nBody",
            'channel_ids' => [$ytAccount->id],
            'video' => UploadedFile::fake()->create('clip.mp4', 512, 'video/mp4'),
            'youtube_title' => 'API YouTube Title',
            'youtube_privacy' => 'private',
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.status', 'scheduled');

        $post = Post::where('user_id', $user->id)->first();
        $this->assertSame(Post::STATUS_SCHEDULED, $post->status);
        $this->assertSame('API YouTube Title', $post->youtube_title);
        $this->assertSame('private', $post->youtube_privacy);
        $this->assertNotNull($post->video_path);
    }

    public function test_title_defaults_from_first_line_of_content(): void
    {
        $post = Post::factory()->make([
            'content' => "Hello World Title\nMore description here",
            'youtube_title' => null,
        ]);

        $this->assertSame('Hello World Title', $post->getYouTubeTitle());
    }

    public function test_made_for_kids_resolves_post_over_channel_over_false(): void
    {
        $accountDefaultFalse = SocialAccount::factory()->youtube()->make([
            'youtube_made_for_kids' => false,
        ]);
        $accountDefaultTrue = SocialAccount::factory()->youtube()->make([
            'youtube_made_for_kids' => true,
        ]);

        $postInherit = Post::factory()->make(['youtube_made_for_kids' => null]);
        $this->assertFalse($postInherit->resolveYouTubeMadeForKids($accountDefaultFalse));
        $this->assertTrue($postInherit->resolveYouTubeMadeForKids($accountDefaultTrue));
        $this->assertFalse($postInherit->resolveYouTubeMadeForKids(null));

        $postOverrideTrue = Post::factory()->make(['youtube_made_for_kids' => true]);
        $this->assertTrue($postOverrideTrue->resolveYouTubeMadeForKids($accountDefaultFalse));

        $postOverrideFalse = Post::factory()->make(['youtube_made_for_kids' => false]);
        $this->assertFalse($postOverrideFalse->resolveYouTubeMadeForKids($accountDefaultTrue));
    }

    public function test_publish_sends_resolved_made_for_kids_in_upload_metadata(): void
    {
        $videoPath = $this->createVideoOnDisk();
        $capturedBody = null;

        Http::fake(function (Request $request) use (&$capturedBody) {
            $url = $request->url();

            if (str_contains($url, 'upload/youtube/v3/videos') && $request->method() === 'POST') {
                $capturedBody = $request->data();

                return Http::response([], 200, [
                    'Location' => 'https://www.googleapis.com/upload/youtube/v3/videos?upload_id=mfk',
                ]);
            }

            if (str_contains($url, 'upload_id=mfk') && $request->method() === 'PUT') {
                return Http::response(['id' => 'yt_mfk_123']);
            }

            return Http::response(['error' => ['message' => 'Unexpected']], 500);
        });

        $user = User::factory()->create();
        $account = SocialAccount::factory()->youtube()->create([
            'user_id' => $user->id,
            'youtube_made_for_kids' => true,
            'token_expires_at' => now()->addHour(),
        ]);
        $post = Post::factory()->withVideo()->create([
            'user_id' => $user->id,
            'video_path' => $videoPath,
            'youtube_made_for_kids' => null,
        ]);
        $postChannel = PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
        ]);

        $result = app(YouTubePublisher::class)->publish($postChannel);

        $this->assertTrue($result->success);
        $this->assertIsArray($capturedBody);
        $this->assertTrue(data_get($capturedBody, 'status.selfDeclaredMadeForKids'));
    }

    public function test_defers_custom_thumbnail_until_processing_finishes(): void
    {
        // thumbnails.set before a Short finishes processing returns 200
        // but is silently ignored, so publish must NOT send it yet.
        $videoPath = $this->createVideoOnDisk();
        Storage::disk('public')->put('posts/thumbnails/thumb.jpg', str_repeat('t', 128));
        $thumbnailRequests = 0;

        Http::fake(function (Request $request) use (&$thumbnailRequests) {
            $url = $request->url();

            if (str_contains($url, 'upload/youtube/v3/videos') && $request->method() === 'POST') {
                return Http::response([], 200, [
                    'Location' => 'https://www.googleapis.com/upload/youtube/v3/videos?upload_id=thumb-ok',
                ]);
            }

            if (str_contains($url, 'upload_id=thumb-ok') && $request->method() === 'PUT') {
                return Http::response(['id' => 'yt_thumb_ok']);
            }

            if (str_contains($url, 'thumbnails/set')) {
                $thumbnailRequests++;

                return Http::response(['kind' => 'youtube#thumbnailSetResponse', 'items' => []]);
            }

            return Http::response(['error' => ['message' => 'Unexpected']], 500);
        });

        $user = User::factory()->create();
        $account = SocialAccount::factory()->youtube()->create([
            'user_id' => $user->id,
            'token_expires_at' => now()->addHour(),
        ]);
        $post = Post::factory()->withVideo()->create([
            'user_id' => $user->id,
            'video_path' => $videoPath,
            'youtube_thumbnail_path' => 'posts/thumbnails/thumb.jpg',
            'youtube_thumbnail_url' => 'https://example.com/storage/posts/thumbnails/thumb.jpg',
        ]);
        $postChannel = PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
        ]);

        $result = app(YouTubePublisher::class)->publish($postChannel);

        $this->assertTrue($result->success);
        $this->assertNull($result->warningMessage);
        $this->assertSame(0, $thumbnailRequests);
        $postChannel->refresh();
        $this->assertSame(PostChannel::YOUTUBE_THUMBNAIL_PENDING, $postChannel->youtube_thumbnail_status);
        $this->assertNotNull($postChannel->youtube_thumbnail_pending_since);
    }

    protected function createPendingThumbnailChannel(string $videoId = 'yt_pending_thumb'): PostChannel
    {
        Storage::fake('public');
        Storage::disk('public')->put('posts/thumbnails/thumb.jpg', str_repeat('t', 128));

        $user = User::factory()->create();
        $account = SocialAccount::factory()->youtube()->create([
            'user_id' => $user->id,
            'token_expires_at' => now()->addHour(),
        ]);
        $post = Post::factory()->withVideo()->create([
            'user_id' => $user->id,
            'video_path' => 'posts/videos/test-video.mp4',
            'youtube_thumbnail_path' => 'posts/thumbnails/thumb.jpg',
        ]);

        return PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
            'status' => PostChannel::STATUS_PUBLISHED,
            'platform_post_id' => $videoId,
            'published_at' => now(),
            'youtube_thumbnail_status' => PostChannel::YOUTUBE_THUMBNAIL_PENDING,
            'youtube_thumbnail_pending_since' => now(),
        ]);
    }

    public function test_deferred_thumbnail_waits_while_processing_then_applies(): void
    {
        $postChannel = $this->createPendingThumbnailChannel();
        $processingStatus = 'processing';
        $thumbnailRequests = 0;

        Http::fake(function (Request $request) use (&$processingStatus, &$thumbnailRequests) {
            $url = $request->url();

            if (str_contains($url, 'youtube/v3/videos') && $request->method() === 'GET') {
                return Http::response([
                    'items' => [[
                        'id' => 'yt_pending_thumb',
                        'processingDetails' => ['processingStatus' => $processingStatus],
                    ]],
                ]);
            }

            if (str_contains($url, 'thumbnails/set')) {
                $thumbnailRequests++;
                $this->assertStringContainsString('videoId=yt_pending_thumb', $url);

                return Http::response(['kind' => 'youtube#thumbnailSetResponse', 'items' => []]);
            }

            return Http::response(['error' => ['message' => 'Unexpected']], 500);
        });

        $this->artisan('posts:apply-youtube-thumbnails')->assertSuccessful();
        $postChannel->refresh();
        $this->assertSame(0, $thumbnailRequests);
        $this->assertSame(PostChannel::YOUTUBE_THUMBNAIL_PENDING, $postChannel->youtube_thumbnail_status);
        $this->assertSame(1, $postChannel->youtube_thumbnail_attempts);

        $processingStatus = 'succeeded';
        $this->artisan('posts:apply-youtube-thumbnails')->assertSuccessful();
        $postChannel->refresh();
        $this->assertSame(1, $thumbnailRequests);
        $this->assertSame(PostChannel::YOUTUBE_THUMBNAIL_APPLIED, $postChannel->youtube_thumbnail_status);
        $this->assertNotNull($postChannel->youtube_thumbnail_applied_at);
        $this->assertNull($postChannel->warning_message);

        // Idempotent: applied thumbnails are never re-sent.
        $this->artisan('posts:apply-youtube-thumbnails')->assertSuccessful();
        $this->assertSame(1, $thumbnailRequests);
    }

    public function test_deferred_thumbnail_failure_keeps_pending_with_visible_warning(): void
    {
        $postChannel = $this->createPendingThumbnailChannel('yt_thumb_fail');

        Http::fake(function (Request $request) {
            $url = $request->url();

            if (str_contains($url, 'youtube/v3/videos') && $request->method() === 'GET') {
                return Http::response([
                    'items' => [[
                        'id' => 'yt_thumb_fail',
                        'processingDetails' => ['processingStatus' => 'succeeded'],
                    ]],
                ]);
            }

            if (str_contains($url, 'thumbnails/set')) {
                return Http::response([
                    'error' => [
                        'code' => 403,
                        'message' => 'The authenticated user doesn\'t have permissions to upload and set custom video thumbnails.',
                        'errors' => [
                            ['reason' => 'forbidden', 'domain' => 'youtube.thumbnail'],
                        ],
                    ],
                ], 403);
            }

            return Http::response(['error' => ['message' => 'Unexpected']], 500);
        });

        $this->artisan('posts:apply-youtube-thumbnails')->assertSuccessful();
        $postChannel->refresh();
        $this->assertSame(PostChannel::YOUTUBE_THUMBNAIL_PENDING, $postChannel->youtube_thumbnail_status);
        $this->assertStringContainsString('custom video thumbnails', (string) $postChannel->warning_message);
    }

    public function test_deferred_thumbnail_expires_after_24_hours_with_warning(): void
    {
        $postChannel = $this->createPendingThumbnailChannel('yt_thumb_old');
        $postChannel->update(['youtube_thumbnail_pending_since' => now()->subHours(25)]);
        Http::fake();

        $this->artisan('posts:apply-youtube-thumbnails')->assertSuccessful();
        $postChannel->refresh();
        $this->assertSame(PostChannel::YOUTUBE_THUMBNAIL_FAILED, $postChannel->youtube_thumbnail_status);
        $this->assertNotNull($postChannel->warning_message);
        Http::assertNothingSent();
    }

    public function test_api_rejects_invalid_thumbnail_type_and_oversized_file(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $plainToken = PersonalAccessToken::generateToken();
        $user->apiTokens()->create([
            'name' => 'Test',
            'token' => PersonalAccessToken::hashToken($plainToken),
        ]);
        $ytAccount = SocialAccount::factory()->youtube()->create(['user_id' => $user->id]);

        $invalidType = $this->withHeaders([
            'Authorization' => 'Bearer '.$plainToken,
        ])->post('/api/v1/posts', [
            'content' => "Title\nBody",
            'channel_ids' => [$ytAccount->id],
            'video' => UploadedFile::fake()->create('clip.mp4', 512, 'video/mp4'),
            'thumbnail' => UploadedFile::fake()->create('thumb.gif', 100, 'image/gif'),
        ]);

        $invalidType->assertStatus(422);
        $invalidType->assertJsonValidationErrors(['thumbnail']);

        $oversized = $this->withHeaders([
            'Authorization' => 'Bearer '.$plainToken,
        ])->post('/api/v1/posts', [
            'content' => "Title\nBody",
            'channel_ids' => [$ytAccount->id],
            'video' => UploadedFile::fake()->create('clip.mp4', 512, 'video/mp4'),
            'thumbnail' => UploadedFile::fake()->image('thumb.jpg')->size(2049),
        ]);

        $oversized->assertStatus(422);
        $oversized->assertJsonValidationErrors(['thumbnail']);
    }

    public function test_api_accepts_made_for_kids_and_thumbnail_and_returns_them(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $plainToken = PersonalAccessToken::generateToken();
        $user->apiTokens()->create([
            'name' => 'Test',
            'token' => PersonalAccessToken::hashToken($plainToken),
        ]);
        $ytAccount = SocialAccount::factory()->youtube()->create(['user_id' => $user->id]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$plainToken,
        ])->post('/api/v1/posts', [
            'content' => "Kids Title\nBody",
            'channel_ids' => [$ytAccount->id],
            'video' => UploadedFile::fake()->create('clip.mp4', 512, 'video/mp4'),
            'youtube_made_for_kids' => true,
            'thumbnail' => UploadedFile::fake()->image('thumb.jpg', 100, 100),
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.youtube_made_for_kids', true);
        $this->assertNotNull($response->json('data.thumbnail_url'));

        $post = Post::where('user_id', $user->id)->first();
        $this->assertTrue($post->resolveYouTubeMadeForKids($ytAccount));
        $this->assertTrue($post->hasYouTubeThumbnail());
    }

    public function test_channel_settings_can_update_youtube_made_for_kids_default(): void
    {
        $user = User::factory()->create();
        $account = SocialAccount::factory()->youtube()->create([
            'user_id' => $user->id,
            'youtube_made_for_kids' => false,
        ]);

        $response = $this->actingAs($user)->put(route('accounts.update', $account), [
            'youtube_made_for_kids' => '1',
        ]);

        $response->assertRedirect(route('accounts.index'));
        $this->assertTrue($account->fresh()->youtube_made_for_kids);
    }
}
