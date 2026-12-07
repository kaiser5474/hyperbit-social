<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\PostChannel;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Publishers\FacebookPagePublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FacebookPublisherTest extends TestCase
{
    use RefreshDatabase;

    public function test_publishes_text_post_to_facebook(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['id' => '12345_67890']),
        ]);

        $user = User::factory()->create();
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $user->id]);
        $post = Post::factory()->create(['user_id' => $user->id, 'content' => 'Test post content']);
        $postChannel = PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
        ]);

        $publisher = app(FacebookPagePublisher::class);
        $result = $publisher->publish($postChannel);

        $this->assertTrue($result->success);
        $this->assertEquals('12345_67890', $result->platformPostId);
    }

    public function test_publishes_photo_post_to_facebook(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'id' => 'photo_123',
                'post_id' => '12345_photo_post',
                'permalink_url' => 'https://www.facebook.com/12345_photo_post',
            ]),
        ]);

        $user = User::factory()->create();
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $user->id]);
        $post = Post::factory()->withMedia()->create([
            'user_id' => $user->id,
            'content' => 'Photo post caption',
        ]);
        $postChannel = PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
        ]);

        $publisher = app(FacebookPagePublisher::class);
        $result = $publisher->publish($postChannel);

        $this->assertTrue($result->success);
        $this->assertEquals('12345_photo_post', $result->platformPostId);

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), '/photos')) {
                return false;
            }

            $data = $request->data();

            return ($data['published'] ?? null) === true
                && ($data['no_story'] ?? null) === false;
        });
    }

    public function test_attaches_unpublished_photo_to_page_feed(): void
    {
        Http::fake(function ($request) {
            if (str_contains($request->url(), '/photos')) {
                return Http::response(['id' => '1266327396763673']);
            }

            if (str_contains($request->url(), '/feed')) {
                return Http::response(['id' => 'page_111_222']);
            }

            return Http::response(['permalink_url' => 'https://www.facebook.com/page_111_222']);
        });

        $user = User::factory()->create();
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $user->id]);
        $post = Post::factory()->withMedia()->create([
            'user_id' => $user->id,
            'content' => 'Eleanor Roosevelt',
        ]);
        $postChannel = PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
        ]);

        $publisher = app(FacebookPagePublisher::class);
        $result = $publisher->publish($postChannel);

        $this->assertTrue($result->success);
        $this->assertEquals('page_111_222', $result->platformPostId);

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), '/feed')) {
                return false;
            }

            $data = $request->data();
            $attached = $data['attached_media'] ?? null;

            return ($data['published'] ?? null) === true
                && is_array($attached)
                && ($attached[0]['media_fbid'] ?? null) === '1266327396763673';
        });
    }

    public function test_photo_without_feed_story_fails(): void
    {
        Http::fake(function ($request) {
            if (str_contains($request->url(), '/photos')) {
                return Http::response(['id' => 'photo_only']);
            }

            if (str_contains($request->url(), '/feed')) {
                return Http::response([]);
            }

            return Http::response([]);
        });

        $user = User::factory()->create();
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $user->id]);
        $post = Post::factory()->withMedia()->create(['user_id' => $user->id]);
        $postChannel = PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
        ]);

        $publisher = app(FacebookPagePublisher::class);
        $result = $publisher->publish($postChannel);

        $this->assertFalse($result->success);
        $this->assertStringContainsString('feed', strtolower($result->errorMessage));
    }

    public function test_handles_api_error_gracefully(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'error' => [
                    'message' => 'Invalid OAuth access token',
                    'type' => 'OAuthException',
                    'code' => 190,
                ],
            ], 400),
        ]);

        $user = User::factory()->create();
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $user->id]);
        $post = Post::factory()->create(['user_id' => $user->id]);
        $postChannel = PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
        ]);

        $publisher = app(FacebookPagePublisher::class);
        $result = $publisher->publish($postChannel);

        $this->assertFalse($result->success);
        $this->assertNotNull($result->errorMessage);
    }

    public function test_maps_unavailable_page_permissions_to_reconnect_guidance(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'error' => [
                    'message' => '(#200) The permission(s) pages_read_engagement,pages_manage_posts are not available.',
                    'type' => 'OAuthException',
                    'code' => 200,
                ],
            ], 403),
        ]);

        $user = User::factory()->create();
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $user->id]);
        $post = Post::factory()->withMedia()->create([
            'user_id' => $user->id,
            'content' => 'Esto es una prueba de Publicacion Programada',
        ]);
        $postChannel = PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
        ]);

        $publisher = app(FacebookPagePublisher::class);
        $result = $publisher->publish($postChannel);

        $this->assertFalse($result->success);
        $this->assertSame('200', $result->errorCode);
        $this->assertStringContainsString('pages_manage_posts', $result->errorMessage);
        $this->assertTrue(
            str_contains(strtolower($result->errorMessage), 'reconnect')
            || str_contains(strtolower($result->errorMessage), 'reconecta')
        );
        $this->assertStringNotContainsString('HTTP request returned status code', $result->errorMessage);
        $this->assertStringNotContainsString('HTTP 403', $result->errorMessage);
    }

    public function test_only_supports_facebook_pages(): void
    {
        $fbAccount = SocialAccount::factory()->facebookPage()->make();
        $igAccount = SocialAccount::factory()->instagram()->make();

        $publisher = app(FacebookPagePublisher::class);

        $this->assertTrue($publisher->supports($fbAccount));
        $this->assertFalse($publisher->supports($igAccount));
    }

    public function test_publishes_video_as_facebook_reel(): void
    {
        Http::fake(function ($request) {
            $url = $request->url();

            if ($request->method() === 'POST' && str_contains($url, '/video_reels')) {
                $data = $request->data();

                if (($data['upload_phase'] ?? null) === 'start') {
                    return Http::response([
                        'video_id' => 'fb_reel_video_1',
                        'upload_url' => 'https://rupload.facebook.com/video-upload/v22.0/fb_reel_video_1',
                    ]);
                }

                if (($data['upload_phase'] ?? null) === 'finish') {
                    return Http::response([
                        'success' => true,
                    ]);
                }
            }

            if ($request->method() === 'POST' && str_contains($url, 'rupload.facebook.com')) {
                $headers = array_change_key_case($request->headers(), CASE_LOWER);
                $fileUrl = $headers['file_url'][0] ?? null;

                if ($fileUrl !== 'https://example.com/storage/posts/videos/test-video.mp4') {
                    return Http::response(['error' => ['message' => 'Unexpected file_url', 'code' => 1]], 500);
                }

                if (! str_starts_with($headers['authorization'][0] ?? '', 'OAuth ')) {
                    return Http::response(['error' => ['message' => 'Missing OAuth header', 'code' => 1]], 500);
                }

                return Http::response(['success' => true]);
            }

            if ($request->method() === 'GET' && str_contains($url, 'fb_reel_video_1')) {
                return Http::response([
                    'permalink_url' => 'https://www.facebook.com/reel/fb_reel_video_1',
                ]);
            }

            return Http::response(['error' => ['message' => 'Unexpected request: '.$url, 'code' => 1]], 500);
        });

        $user = User::factory()->create();
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $user->id]);
        $post = Post::factory()->withVideo()->create([
            'user_id' => $user->id,
            'content' => 'Facebook Reel caption',
        ]);
        $postChannel = PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
        ]);

        $publisher = app(FacebookPagePublisher::class);
        $result = $publisher->publish($postChannel);

        $this->assertTrue($result->success);
        $this->assertSame('fb_reel_video_1', $result->platformPostId);
        $this->assertSame('https://www.facebook.com/reel/fb_reel_video_1', $result->permalink);

        Http::assertSent(function ($request) {
            return $request->method() === 'POST'
                && str_contains($request->url(), '/video_reels')
                && ($request->data()['upload_phase'] ?? null) === 'start';
        });

        Http::assertSent(function ($request) {
            return $request->method() === 'POST'
                && str_contains($request->url(), 'rupload.facebook.com');
        });

        Http::assertSent(function ($request) {
            $data = $request->data();

            return $request->method() === 'POST'
                && str_contains($request->url(), '/video_reels')
                && ($data['upload_phase'] ?? null) === 'finish'
                && ($data['video_state'] ?? null) === 'PUBLISHED'
                && ($data['video_id'] ?? null) === 'fb_reel_video_1'
                && ($data['description'] ?? null) === 'Facebook Reel caption';
        });
    }
}
