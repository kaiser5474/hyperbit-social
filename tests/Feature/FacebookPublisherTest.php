<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\PostChannel;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Meta\MetaApiException;
use App\Services\Meta\MetaGraphClient;
use App\Services\Publishers\FacebookPagePublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FacebookPublisherTest extends TestCase
{
    use RefreshDatabase;

    protected function createVideoOnDisk(string $contents = 'fake-video-bytes'): string
    {
        Storage::fake('public');
        $path = 'posts/videos/test-video.mp4';
        Storage::disk('public')->put($path, $contents);

        return $path;
    }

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
        $this->assertNull($result->firstCommentId);
        $this->assertNull($result->firstCommentError);
    }

    public function test_publishes_first_comment_on_text_post(): void
    {
        Http::fake(function (Request $request) {
            $url = $request->url();

            if ($request->method() === 'POST' && str_contains($url, '/feed')) {
                return Http::response(['id' => '12345_67890']);
            }

            if ($request->method() === 'POST' && str_contains($url, '/12345_67890/comments')) {
                return Http::response(['id' => 'comment_abc']);
            }

            if ($request->method() === 'GET') {
                return Http::response(['permalink_url' => 'https://www.facebook.com/12345_67890']);
            }

            return Http::response(['error' => ['message' => 'Unexpected: '.$url, 'code' => 1]], 500);
        });

        $user = User::factory()->create();
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $user->id]);
        $post = Post::factory()->create([
            'user_id' => $user->id,
            'content' => 'Test post content',
            'first_comment' => 'https://example.com/article?utm_source=fb',
        ]);
        $postChannel = PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
        ]);

        $publisher = app(FacebookPagePublisher::class);
        $result = $publisher->publish($postChannel);

        $this->assertTrue($result->success);
        $this->assertEquals('12345_67890', $result->platformPostId);
        $this->assertSame('comment_abc', $result->firstCommentId);
        $this->assertNull($result->firstCommentError);
        $this->assertNull($result->warningMessage);

        Http::assertSent(function (Request $request) {
            return $request->method() === 'POST'
                && str_contains($request->url(), '/12345_67890/comments')
                && ($request->data()['message'] ?? null) === 'https://example.com/article?utm_source=fb';
        });
    }

    public function test_publishes_first_comment_on_photo_using_feed_post_id(): void
    {
        Http::fake(function (Request $request) {
            $url = $request->url();

            if ($request->method() === 'POST' && str_contains($url, '/photos')) {
                return Http::response([
                    'id' => 'photo_123',
                    'post_id' => 'page_111_feed_222',
                ]);
            }

            if ($request->method() === 'POST' && str_contains($url, '/page_111_feed_222/comments')) {
                return Http::response(['id' => 'comment_photo_1']);
            }

            if ($request->method() === 'GET') {
                return Http::response(['permalink_url' => 'https://www.facebook.com/page_111_feed_222']);
            }

            return Http::response(['error' => ['message' => 'Unexpected: '.$url, 'code' => 1]], 500);
        });

        $user = User::factory()->create();
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $user->id]);
        $post = Post::factory()->withMedia()->create([
            'user_id' => $user->id,
            'content' => 'Photo caption without link',
            'first_comment' => 'Read more: https://example.com/story?utm_medium=first_comment',
        ]);
        $postChannel = PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
        ]);

        $publisher = app(FacebookPagePublisher::class);
        $result = $publisher->publish($postChannel);

        $this->assertTrue($result->success);
        $this->assertEquals('page_111_feed_222', $result->platformPostId);
        $this->assertSame('comment_photo_1', $result->firstCommentId);
        $this->assertNull($result->firstCommentError);

        Http::assertSent(function (Request $request) {
            return str_contains($request->url(), '/page_111_feed_222/comments');
        });

        Http::assertNotSent(function (Request $request) {
            return str_contains($request->url(), '/photo_123/comments');
        });
    }

    public function test_first_comment_failure_keeps_post_published(): void
    {
        Http::fake(function (Request $request) {
            $url = $request->url();

            if ($request->method() === 'POST' && str_contains($url, '/feed')) {
                return Http::response(['id' => '12345_67890']);
            }

            if ($request->method() === 'POST' && str_contains($url, '/comments')) {
                return Http::response([
                    'error' => [
                        'message' => '(#200) Requires pages_manage_engagement permission to manage the object',
                        'type' => 'OAuthException',
                        'code' => 200,
                    ],
                ], 403);
            }

            if ($request->method() === 'GET') {
                return Http::response(['permalink_url' => 'https://www.facebook.com/12345_67890']);
            }

            return Http::response(['error' => ['message' => 'Unexpected: '.$url, 'code' => 1]], 500);
        });

        $user = User::factory()->create();
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $user->id]);
        $post = Post::factory()->create([
            'user_id' => $user->id,
            'content' => 'Main post body',
            'first_comment' => 'https://example.com/link',
        ]);
        $postChannel = PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
        ]);

        $publisher = app(FacebookPagePublisher::class);
        $result = $publisher->publish($postChannel);

        $this->assertTrue($result->success);
        $this->assertEquals('12345_67890', $result->platformPostId);
        $this->assertNull($result->firstCommentId);
        $this->assertNotNull($result->firstCommentError);
        $this->assertNotNull($result->warningMessage);
        $this->assertStringContainsString('pages_manage_engagement', $result->firstCommentError);

        $postChannel->markAsPublished(
            $result->platformPostId,
            $result->permalink,
            $result->warningMessage,
            $result->firstCommentId,
            $result->firstCommentError
        );

        $this->assertTrue($postChannel->fresh()->isPublished());
        $this->assertSame($result->firstCommentError, $postChannel->fresh()->first_comment_error);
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

    public function test_publishes_video_as_facebook_reel_via_binary_upload(): void
    {
        $videoBytes = 'fake-reel-binary-content';
        $videoPath = $this->createVideoOnDisk($videoBytes);

        Http::fake(function (Request $request) use ($videoBytes) {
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

                if (isset($headers['file_url'])) {
                    return Http::response(['error' => ['message' => 'Expected binary upload, not file_url', 'code' => 1]], 500);
                }

                if (! str_starts_with($headers['authorization'][0] ?? '', 'OAuth ')) {
                    return Http::response(['error' => ['message' => 'Missing OAuth header', 'code' => 1]], 500);
                }

                if (($headers['offset'][0] ?? null) !== '0') {
                    return Http::response(['error' => ['message' => 'Missing offset', 'code' => 1]], 500);
                }

                if (($headers['file_size'][0] ?? null) !== (string) strlen($videoBytes)) {
                    return Http::response(['error' => ['message' => 'Unexpected file_size', 'code' => 1]], 500);
                }

                $contentType = $headers['content-type'][0] ?? '';
                if (! str_contains($contentType, 'application/octet-stream')) {
                    return Http::response(['error' => ['message' => 'Expected octet-stream', 'code' => 1]], 500);
                }

                if ($request->body() !== $videoBytes) {
                    return Http::response(['error' => ['message' => 'Unexpected binary body', 'code' => 1]], 500);
                }

                if ($request->body() === '[]' || $request->body() === '{}') {
                    return Http::response(['error' => ['message' => 'JSON body not allowed', 'code' => 1]], 500);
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
            'video_path' => $videoPath,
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

        Http::assertSent(function (Request $request) {
            return $request->method() === 'POST'
                && str_contains($request->url(), '/video_reels')
                && ($request->data()['upload_phase'] ?? null) === 'start';
        });

        Http::assertSent(function (Request $request) use ($videoBytes) {
            $headers = array_change_key_case($request->headers(), CASE_LOWER);

            return $request->method() === 'POST'
                && str_contains($request->url(), 'rupload.facebook.com')
                && ! isset($headers['file_url'])
                && $request->body() === $videoBytes
                && $request->body() !== '[]';
        });

        Http::assertSent(function (Request $request) {
            $data = $request->data();

            return $request->method() === 'POST'
                && str_contains($request->url(), '/video_reels')
                && ($data['upload_phase'] ?? null) === 'finish'
                && ($data['video_state'] ?? null) === 'PUBLISHED'
                && ($data['video_id'] ?? null) === 'fb_reel_video_1'
                && ($data['description'] ?? null) === 'Facebook Reel caption';
        });
    }

    public function test_facebook_reel_file_url_fallback_sends_empty_body(): void
    {
        // No local file on disk — publisher must use file_url with an empty body.
        Http::fake(function (Request $request) {
            $url = $request->url();

            if ($request->method() === 'POST' && str_contains($url, '/video_reels')) {
                $data = $request->data();

                if (($data['upload_phase'] ?? null) === 'start') {
                    return Http::response([
                        'video_id' => 'fb_reel_url_only',
                        'upload_url' => 'https://rupload.facebook.com/video-upload/v22.0/fb_reel_url_only',
                    ]);
                }

                if (($data['upload_phase'] ?? null) === 'finish') {
                    return Http::response(['success' => true]);
                }
            }

            if ($request->method() === 'POST' && str_contains($url, 'rupload.facebook.com')) {
                $headers = array_change_key_case($request->headers(), CASE_LOWER);
                $fileUrl = $headers['file_url'][0] ?? null;

                if ($fileUrl !== 'https://example.com/storage/posts/videos/test-video.mp4') {
                    return Http::response(['error' => ['message' => 'Unexpected file_url', 'code' => 1]], 500);
                }

                if ($request->body() !== '') {
                    return Http::response([
                        'error' => ['message' => 'file_url upload must send empty body, got: '.$request->body(), 'code' => 1],
                    ], 500);
                }

                return Http::response(['success' => true]);
            }

            if ($request->method() === 'GET' && str_contains($url, 'fb_reel_url_only')) {
                return Http::response([
                    'permalink_url' => 'https://www.facebook.com/reel/fb_reel_url_only',
                ]);
            }

            return Http::response(['error' => ['message' => 'Unexpected request: '.$url, 'code' => 1]], 500);
        });

        $user = User::factory()->create();
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $user->id]);
        $post = Post::factory()->withVideo()->create([
            'user_id' => $user->id,
            'content' => 'URL-only Reel',
        ]);
        $postChannel = PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
        ]);

        $publisher = app(FacebookPagePublisher::class);
        $result = $publisher->publish($postChannel);

        $this->assertTrue($result->success, $result->errorMessage ?? '');
        $this->assertSame('fb_reel_url_only', $result->platformPostId);

        Http::assertSent(function (Request $request) {
            $headers = array_change_key_case($request->headers(), CASE_LOWER);

            return str_contains($request->url(), 'rupload.facebook.com')
                && ($headers['file_url'][0] ?? null) === 'https://example.com/storage/posts/videos/test-video.mp4'
                && $request->body() === '';
        });
    }

    public function test_facebook_reel_falls_back_to_file_url_when_binary_fails(): void
    {
        $videoBytes = 'binary-then-fallback';
        $videoPath = $this->createVideoOnDisk($videoBytes);
        $startCount = 0;

        Http::fake(function (Request $request) use (&$startCount) {
            $url = $request->url();

            if ($request->method() === 'POST' && str_contains($url, '/video_reels')) {
                $data = $request->data();

                if (($data['upload_phase'] ?? null) === 'start') {
                    $startCount++;

                    return Http::response([
                        'video_id' => 'fb_reel_fallback_'.$startCount,
                        'upload_url' => 'https://rupload.facebook.com/video-upload/v22.0/fb_reel_fallback_'.$startCount,
                    ]);
                }

                if (($data['upload_phase'] ?? null) === 'finish') {
                    return Http::response(['success' => true]);
                }
            }

            if ($request->method() === 'POST' && str_contains($url, 'rupload.facebook.com')) {
                $headers = array_change_key_case($request->headers(), CASE_LOWER);

                if (! isset($headers['file_url'])) {
                    return Http::response([
                        'debug_info' => [
                            'type' => 'BinaryUploadError',
                            'message' => 'Simulated binary failure',
                        ],
                    ], 422);
                }

                if ($request->body() !== '') {
                    return Http::response(['error' => ['message' => 'Expected empty body', 'code' => 1]], 500);
                }

                return Http::response(['success' => true]);
            }

            if ($request->method() === 'GET' && str_contains($url, 'fb_reel_fallback_2')) {
                return Http::response([
                    'permalink_url' => 'https://www.facebook.com/reel/fb_reel_fallback_2',
                ]);
            }

            return Http::response(['error' => ['message' => 'Unexpected request: '.$url, 'code' => 1]], 500);
        });

        $user = User::factory()->create();
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $user->id]);
        $post = Post::factory()->withVideo()->create([
            'user_id' => $user->id,
            'video_path' => $videoPath,
            'content' => 'Fallback Reel',
        ]);
        $postChannel = PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
        ]);

        $publisher = app(FacebookPagePublisher::class);
        $result = $publisher->publish($postChannel);

        $this->assertTrue($result->success, $result->errorMessage ?? '');
        $this->assertSame('fb_reel_fallback_2', $result->platformPostId);
        $this->assertSame(2, $startCount);
    }

    public function test_rupload_debug_info_is_surfaced_in_meta_exception(): void
    {
        Http::fake([
            'rupload.facebook.com/*' => Http::response([
                'debug_info' => [
                    'type' => 'FileUrlProcessingError',
                    'message' => 'Unable to fetch media from URL, got status code: 429 Too Many Requests',
                ],
            ], 422),
        ]);

        $client = app(MetaGraphClient::class);

        try {
            $client->uploadFacebookReelFromUrl(
                'https://rupload.facebook.com/video-upload/v22.0/vid',
                'page-token',
                'https://example.com/video.mp4'
            );
            $this->fail('Expected MetaApiException');
        } catch (MetaApiException $e) {
            $this->assertStringContainsString('FileUrlProcessingError', $e->getMessage());
            $this->assertStringContainsString('429 Too Many Requests', $e->getMessage());
            $this->assertSame('FileUrlProcessingError', $e->getErrorType());
            $this->assertSame(422, $e->getCode());
        }
    }
}
