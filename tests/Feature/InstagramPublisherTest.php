<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\PostChannel;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Publishers\InstagramPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InstagramPublisherTest extends TestCase
{
    use RefreshDatabase;

    public function test_publishes_image_post_to_instagram_with_permalink(): void
    {
        Http::fake(function (Request $request) {
            $url = $request->url();

            if ($request->method() === 'POST' && str_contains($url, '/media_publish')) {
                return Http::response(['id' => 'ig_media_456']);
            }

            if ($request->method() === 'POST' && str_contains($url, '/media')) {
                return Http::response(['id' => 'container_123']);
            }

            if ($request->method() === 'GET' && str_contains($url, 'ig_media_456')) {
                return Http::response(['permalink' => 'https://www.instagram.com/p/SHORTCODE123/']);
            }

            if ($request->method() === 'GET' && str_contains($url, 'container_123')) {
                return Http::response(['status_code' => 'FINISHED']);
            }

            return Http::response(['error' => ['message' => 'Unexpected request', 'code' => 1]], 500);
        });

        $user = User::factory()->create();
        $account = SocialAccount::factory()->instagram()->create(['user_id' => $user->id]);
        $post = Post::factory()->withMedia()->create([
            'user_id' => $user->id,
            'content' => 'Instagram caption',
        ]);
        $postChannel = PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
        ]);

        $publisher = app(InstagramPublisher::class);
        $result = $publisher->publish($postChannel);

        $this->assertTrue($result->success);
        $this->assertSame('ig_media_456', $result->platformPostId);
        $this->assertSame('https://www.instagram.com/p/SHORTCODE123/', $result->permalink);
    }

    public function test_fails_without_image_or_video(): void
    {
        $user = User::factory()->create();
        $account = SocialAccount::factory()->instagram()->create(['user_id' => $user->id]);
        $post = Post::factory()->create(['user_id' => $user->id]);
        $postChannel = PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
        ]);

        $publisher = app(InstagramPublisher::class);
        $result = $publisher->publish($postChannel);

        $this->assertFalse($result->success);
        $this->assertEquals('MEDIA_REQUIRED', $result->errorCode);
    }

    public function test_publishes_reel_with_polling_then_publish(): void
    {
        $pollCount = 0;

        Http::fake(function (Request $request) use (&$pollCount) {
            $url = $request->url();

            if ($request->method() === 'POST' && str_contains($url, '/media_publish')) {
                return Http::response(['id' => 'ig_reel_999']);
            }

            if ($request->method() === 'POST' && str_contains($url, '/media')) {
                $data = $request->data();

                if (($data['media_type'] ?? null) !== 'REELS') {
                    return Http::response(['error' => ['message' => 'Expected REELS container', 'code' => 1]], 500);
                }

                if (($data['video_url'] ?? null) !== 'https://example.com/storage/posts/videos/test-video.mp4') {
                    return Http::response(['error' => ['message' => 'Unexpected video_url', 'code' => 1]], 500);
                }

                if (($data['share_to_feed'] ?? null) !== 'true') {
                    return Http::response(['error' => ['message' => 'share_to_feed required', 'code' => 1]], 500);
                }

                return Http::response(['id' => 'reel_container_1']);
            }

            if ($request->method() === 'GET' && str_contains($url, 'ig_reel_999')) {
                return Http::response(['permalink' => 'https://www.instagram.com/reel/REELCODE/']);
            }

            if ($request->method() === 'GET' && str_contains($url, 'reel_container_1')) {
                $pollCount++;

                return Http::response([
                    'status_code' => $pollCount === 1 ? 'IN_PROGRESS' : 'FINISHED',
                ]);
            }

            return Http::response(['error' => ['message' => 'Unexpected request', 'code' => 1]], 500);
        });

        $user = User::factory()->create();
        $account = SocialAccount::factory()->instagram()->create(['user_id' => $user->id]);
        $post = Post::factory()->withVideo()->create([
            'user_id' => $user->id,
            'content' => 'Reel caption',
        ]);
        $postChannel = PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
        ]);

        $publisher = app(InstagramPublisher::class);
        $result = $publisher->publish($postChannel);

        $this->assertTrue($result->success);
        $this->assertSame('ig_reel_999', $result->platformPostId);
        $this->assertSame('https://www.instagram.com/reel/REELCODE/', $result->permalink);
        $this->assertGreaterThanOrEqual(2, $pollCount);
    }

    public function test_reel_container_error_fails(): void
    {
        Http::fake(function (Request $request) {
            $url = $request->url();

            if ($request->method() === 'POST' && str_contains($url, '/media')) {
                return Http::response(['id' => 'reel_container_err']);
            }

            if ($request->method() === 'GET' && str_contains($url, 'reel_container_err')) {
                return Http::response(['status_code' => 'ERROR']);
            }

            return Http::response(['error' => ['message' => 'Unexpected request', 'code' => 1]], 500);
        });

        $user = User::factory()->create();
        $account = SocialAccount::factory()->instagram()->create(['user_id' => $user->id]);
        $post = Post::factory()->withVideo()->create(['user_id' => $user->id]);
        $postChannel = PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
        ]);

        $publisher = app(InstagramPublisher::class);
        $result = $publisher->publish($postChannel);

        $this->assertFalse($result->success);
        $this->assertSame('CONTAINER_ERROR', $result->errorCode);
    }

    public function test_reel_fetch_429_error_is_surfaced_and_retried_once(): void
    {
        $mediaPosts = 0;
        $pollsByContainer = [];

        Http::fake(function (Request $request) use (&$mediaPosts, &$pollsByContainer) {
            $url = $request->url();

            if ($request->method() === 'POST' && str_contains($url, '/media') && ! str_contains($url, 'media_publish')) {
                $mediaPosts++;

                return Http::response(['id' => 'reel_container_retry_'.$mediaPosts]);
            }

            if ($request->method() === 'GET' && str_contains($url, 'reel_container_retry_')) {
                preg_match('/reel_container_retry_(\d+)/', $url, $matches);
                $id = $matches[0] ?? $url;
                $pollsByContainer[$id] = ($pollsByContainer[$id] ?? 0) + 1;

                if (str_contains($url, 'reel_container_retry_1')) {
                    return Http::response([
                        'status_code' => 'ERROR',
                        'status' => 'Unable to fetch media from URL, got status code: 429 Too Many Requests',
                    ]);
                }

                return Http::response(['status_code' => 'FINISHED']);
            }

            if ($request->method() === 'POST' && str_contains($url, '/media_publish')) {
                return Http::response(['id' => 'ig_reel_after_retry']);
            }

            if ($request->method() === 'GET' && str_contains($url, 'ig_reel_after_retry')) {
                return Http::response(['permalink' => 'https://www.instagram.com/reel/AFTERRETRY/']);
            }

            return Http::response(['error' => ['message' => 'Unexpected request', 'code' => 1]], 500);
        });

        $user = User::factory()->create();
        $account = SocialAccount::factory()->instagram()->create(['user_id' => $user->id]);
        $post = Post::factory()->withVideo()->create(['user_id' => $user->id]);
        $postChannel = PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
        ]);

        $publisher = app(InstagramPublisher::class);
        $result = $publisher->publish($postChannel);

        $this->assertTrue($result->success, $result->errorMessage ?? '');
        $this->assertSame('ig_reel_after_retry', $result->platformPostId);
        $this->assertSame(2, $mediaPosts);
    }

    public function test_reel_fetch_429_error_message_is_clear_when_retry_also_fails(): void
    {
        Http::fake(function (Request $request) {
            $url = $request->url();

            if ($request->method() === 'POST' && str_contains($url, '/media') && ! str_contains($url, 'media_publish')) {
                return Http::response(['id' => 'reel_container_429_'.uniqid()]);
            }

            if ($request->method() === 'GET' && str_contains($url, 'reel_container_429_')) {
                return Http::response([
                    'status_code' => 'ERROR',
                    'status' => 'Unable to fetch media from URL, got status code: 429 Too Many Requests',
                ]);
            }

            return Http::response(['error' => ['message' => 'Unexpected request', 'code' => 1]], 500);
        });

        $user = User::factory()->create();
        $account = SocialAccount::factory()->instagram()->create(['user_id' => $user->id]);
        $post = Post::factory()->withVideo()->create(['user_id' => $user->id]);
        $postChannel = PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
        ]);

        $publisher = app(InstagramPublisher::class);
        $result = $publisher->publish($postChannel);

        $this->assertFalse($result->success);
        $this->assertSame('CONTAINER_ERROR', $result->errorCode);
        $this->assertNotNull($result->errorMessage);
        $this->assertTrue(
            str_contains(strtolower($result->errorMessage), '429')
            || str_contains(strtolower($result->errorMessage), 'fetch')
            || str_contains(strtolower($result->errorMessage), 'hostinger')
        );
    }

    public function test_handles_container_processing_error(): void
    {
        Http::fake(function (Request $request) {
            $url = $request->url();

            if ($request->method() === 'POST' && str_contains($url, '/media')) {
                return Http::response(['id' => 'container_123']);
            }

            if ($request->method() === 'GET' && str_contains($url, 'container_123')) {
                return Http::response(['status_code' => 'ERROR']);
            }

            return Http::response(['error' => ['message' => 'Unexpected request', 'code' => 1]], 500);
        });

        $user = User::factory()->create();
        $account = SocialAccount::factory()->instagram()->create(['user_id' => $user->id]);
        $post = Post::factory()->withMedia()->create(['user_id' => $user->id]);
        $postChannel = PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
        ]);

        $publisher = app(InstagramPublisher::class);
        $result = $publisher->publish($postChannel);

        $this->assertFalse($result->success);
    }

    public function test_resumes_existing_container_without_recreating(): void
    {
        Http::fake(function (Request $request) {
            $url = $request->url();

            if ($request->method() === 'POST' && str_contains($url, '/media_publish')) {
                return Http::response(['id' => 'ig_media_789']);
            }

            if ($request->method() === 'POST' && str_contains($url, '/media')) {
                return Http::response(['error' => ['message' => 'Should not recreate', 'code' => 1]], 500);
            }

            if ($request->method() === 'GET' && str_contains($url, 'ig_media_789')) {
                return Http::response(['permalink' => 'https://www.instagram.com/p/RESUME123/']);
            }

            if ($request->method() === 'GET' && str_contains($url, 'existing_container')) {
                return Http::response(['status_code' => 'FINISHED']);
            }

            return Http::response(['error' => ['message' => 'Unexpected request', 'code' => 1]], 500);
        });

        $user = User::factory()->create();
        $account = SocialAccount::factory()->instagram()->create(['user_id' => $user->id]);
        $post = Post::factory()->withMedia()->create(['user_id' => $user->id]);
        $postChannel = PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
            'status' => PostChannel::STATUS_PUBLISHING,
            'container_id' => 'existing_container',
            'container_status' => 'IN_PROGRESS',
        ]);

        $publisher = app(InstagramPublisher::class);
        $result = $publisher->publish($postChannel);

        $this->assertTrue($result->success);
        $this->assertSame('ig_media_789', $result->platformPostId);
        $this->assertSame('https://www.instagram.com/p/RESUME123/', $result->permalink);
    }

    public function test_only_supports_instagram_accounts(): void
    {
        $fbAccount = SocialAccount::factory()->facebookPage()->make();
        $igAccount = SocialAccount::factory()->instagram()->make();

        $publisher = app(InstagramPublisher::class);

        $this->assertFalse($publisher->supports($fbAccount));
        $this->assertTrue($publisher->supports($igAccount));
    }

    public function test_handles_instagram_media_fetch_error(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'error' => [
                    'message' => 'The image_url could not fetch the image. Download failed.',
                    'type' => 'OAuthException',
                    'code' => 100,
                ],
            ], 400),
        ]);

        $user = User::factory()->create();
        $account = SocialAccount::factory()->instagram()->create(['user_id' => $user->id]);
        $post = Post::factory()->withMedia()->create(['user_id' => $user->id]);
        $postChannel = PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
        ]);

        $publisher = app(InstagramPublisher::class);
        $result = $publisher->publish($postChannel);

        $this->assertFalse($result->success);
        $this->assertStringContainsString('JPEG', $result->errorMessage);
    }

    public function test_handles_instagram_permission_error(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'error' => [
                    'message' => '(#200) The permission(s) instagram_content_publish are not available.',
                    'type' => 'OAuthException',
                    'code' => 200,
                ],
            ], 403),
        ]);

        $user = User::factory()->create();
        $account = SocialAccount::factory()->instagram()->create(['user_id' => $user->id]);
        $post = Post::factory()->withMedia()->create(['user_id' => $user->id]);
        $postChannel = PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
        ]);

        $publisher = app(InstagramPublisher::class);
        $result = $publisher->publish($postChannel);

        $this->assertFalse($result->success);
        $this->assertStringContainsString('instagram_content_publish', $result->errorMessage);
    }

    public function test_store_requires_image_or_video_when_instagram_selected(): void
    {
        $user = User::factory()->create();
        $igAccount = SocialAccount::factory()->instagram()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('posts.store'), [
            'content' => 'Test post without image',
            'channels' => [$igAccount->id],
            'action' => 'schedule',
            'scheduled_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'timezone' => 'America/New_York',
        ]);

        $response->assertSessionHasErrors('media');
        $this->assertStringContainsString(
            'Instagram',
            session('errors')->first('media')
        );
    }

    public function test_store_allows_instagram_with_video_only(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $igAccount = SocialAccount::factory()->instagram()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('posts.store'), [
            'content' => 'Test Reel for Instagram',
            'channels' => [$igAccount->id],
            'action' => 'schedule',
            'scheduled_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'timezone' => 'America/New_York',
            'video' => UploadedFile::fake()->create('reel.mp4', 2048, 'video/mp4'),
        ]);

        $response->assertSessionDoesntHaveErrors('media');
        $response->assertRedirect(route('posts.index'));
    }

    public function test_store_allows_no_image_when_only_facebook_selected(): void
    {
        $user = User::factory()->create();
        $fbAccount = SocialAccount::factory()->facebookPage()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('posts.store'), [
            'content' => 'Test post without image for Facebook',
            'channels' => [$fbAccount->id],
            'action' => 'schedule',
            'scheduled_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'timezone' => 'America/New_York',
        ]);

        $response->assertSessionDoesntHaveErrors('media');
        $response->assertRedirect(route('posts.index'));
    }

    public function test_store_allows_instagram_with_image(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $igAccount = SocialAccount::factory()->instagram()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('posts.store'), [
            'content' => 'Test post with image for Instagram',
            'channels' => [$igAccount->id],
            'action' => 'schedule',
            'scheduled_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'timezone' => 'America/New_York',
            'media' => UploadedFile::fake()->image('test.jpg'),
        ]);

        $response->assertSessionDoesntHaveErrors('media');
        $response->assertRedirect(route('posts.index'));
    }

    public function test_update_requires_image_when_adding_instagram_channel(): void
    {
        $user = User::factory()->create();
        $fbAccount = SocialAccount::factory()->facebookPage()->create(['user_id' => $user->id]);
        $igAccount = SocialAccount::factory()->instagram()->create(['user_id' => $user->id]);
        $post = Post::factory()->create(['user_id' => $user->id]);
        $post->channels()->attach($fbAccount->id, ['status' => 'pending']);

        $response = $this->actingAs($user)->put(route('posts.update', $post), [
            'content' => 'Updated post',
            'channels' => [$fbAccount->id, $igAccount->id],
            'timezone' => 'America/New_York',
        ]);

        $response->assertSessionHasErrors('media');
    }

    public function test_update_allows_instagram_when_post_has_existing_image(): void
    {
        $user = User::factory()->create();
        $igAccount = SocialAccount::factory()->instagram()->create(['user_id' => $user->id]);
        $post = Post::factory()->withMedia()->create(['user_id' => $user->id]);
        $post->channels()->attach($igAccount->id, ['status' => 'pending']);

        $response = $this->actingAs($user)->put(route('posts.update', $post), [
            'content' => 'Updated post with existing image',
            'channels' => [$igAccount->id],
            'timezone' => 'America/New_York',
        ]);

        $response->assertSessionDoesntHaveErrors('media');
    }

    public function test_update_rejects_removing_image_when_instagram_selected(): void
    {
        $user = User::factory()->create();
        $igAccount = SocialAccount::factory()->instagram()->create(['user_id' => $user->id]);
        $post = Post::factory()->withMedia()->create(['user_id' => $user->id]);
        $post->channels()->attach($igAccount->id, ['status' => 'pending']);

        $response = $this->actingAs($user)->put(route('posts.update', $post), [
            'content' => 'Updated post removing image',
            'channels' => [$igAccount->id],
            'timezone' => 'America/New_York',
            'remove_media' => true,
        ]);

        $response->assertSessionHasErrors('media');
    }

    public function test_update_allows_instagram_when_post_has_existing_video(): void
    {
        $user = User::factory()->create();
        $igAccount = SocialAccount::factory()->instagram()->create(['user_id' => $user->id]);
        $post = Post::factory()->withVideo()->create(['user_id' => $user->id]);
        $post->channels()->attach($igAccount->id, ['status' => 'pending']);

        $response = $this->actingAs($user)->put(route('posts.update', $post), [
            'content' => 'Updated post with existing video',
            'channels' => [$igAccount->id],
            'timezone' => 'America/New_York',
        ]);

        $response->assertSessionDoesntHaveErrors('media');
    }
}
