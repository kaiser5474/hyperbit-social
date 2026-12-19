<?php

namespace Tests\Feature;

use App\Models\PersonalAccessToken;
use App\Models\Post;
use App\Models\PostChannel;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ApiPostsTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->user = User::factory()->create();
        $plainToken = PersonalAccessToken::generateToken();

        $this->user->apiTokens()->create([
            'name' => 'Test Token',
            'token' => PersonalAccessToken::hashToken($plainToken),
        ]);

        $this->token = $plainToken;
    }

    protected function apiHeaders(): array
    {
        return ['Authorization' => 'Bearer '.$this->token];
    }

    public function test_can_create_scheduled_post(): void
    {
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $this->user->id]);

        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/v1/posts', [
            'content' => 'Test scheduled post via API',
            'channel_ids' => [$account->id],
            'scheduled_at' => now()->addDay()->toIso8601String(),
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.status', 'scheduled');
        $response->assertJsonPath('data.content', 'Test scheduled post via API');

        $this->assertDatabaseHas('posts', [
            'user_id' => $this->user->id,
            'content' => 'Test scheduled post via API',
            'status' => Post::STATUS_SCHEDULED,
        ]);
    }

    public function test_can_create_post_with_uploaded_image(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['id' => '12345_67890', 'permalink_url' => 'https://facebook.com/post/123']),
        ]);

        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $this->user->id]);
        $image = UploadedFile::fake()->image('test.jpg', 640, 480);

        $response = $this->withHeaders($this->apiHeaders())->post('/api/v1/posts', [
            'content' => 'Post with image',
            'channel_ids' => [$account->id],
            'image' => $image,
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.content', 'Post with image');

        $post = Post::where('user_id', $this->user->id)->first();
        $this->assertNotNull($post->media_path);
        Storage::disk('public')->assertExists($post->media_path);
    }

    public function test_can_create_post_with_image_url(): void
    {
        Http::fake([
            'example.com/*' => Http::response(
                file_get_contents(__DIR__.'/../fixtures/test-image.jpg') ?: str_repeat('x', 1000),
                200,
                ['Content-Type' => 'image/jpeg']
            ),
            'graph.facebook.com/*' => Http::response(['id' => '12345_67890', 'permalink_url' => 'https://facebook.com/post/123']),
        ]);

        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $this->user->id]);

        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/v1/posts', [
            'content' => 'Post with image URL',
            'channel_ids' => [$account->id],
            'image_url' => 'https://example.com/image.jpg',
        ]);

        $response->assertStatus(201);

        $post = Post::where('user_id', $this->user->id)->first();
        $this->assertNotNull($post->media_path);
    }

    public function test_image_url_validates_mime_type(): void
    {
        Http::fake([
            'example.com/*' => Http::response('not an image', 200, ['Content-Type' => 'text/plain']),
        ]);

        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $this->user->id]);

        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/v1/posts', [
            'content' => 'Post with invalid image',
            'channel_ids' => [$account->id],
            'image_url' => 'https://example.com/file.txt',
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('errors.image_url.0', __('Invalid image type. Allowed: JPG, PNG, GIF.'));
    }

    public function test_image_url_validates_size(): void
    {
        Http::fake([
            'example.com/*' => Http::response(str_repeat('x', 11 * 1024 * 1024), 200, ['Content-Type' => 'image/jpeg']),
        ]);

        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $this->user->id]);

        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/v1/posts', [
            'content' => 'Post with large image',
            'channel_ids' => [$account->id],
            'image_url' => 'https://example.com/huge.jpg',
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('errors.image_url.0', __('Image exceeds 10MB limit.'));
    }

    public function test_instagram_requires_image_or_video(): void
    {
        $account = SocialAccount::factory()->instagram()->create(['user_id' => $this->user->id]);

        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/v1/posts', [
            'content' => 'Instagram post without image',
            'channel_ids' => [$account->id],
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('errors.image.0', __('Instagram posts require an image or video.'));
    }

    public function test_instagram_accepts_video_without_image(): void
    {
        Http::fake([
            'example.com/*' => Http::response('fake-video-bytes', 200, ['Content-Type' => 'video/mp4']),
        ]);

        $account = SocialAccount::factory()->instagram()->create(['user_id' => $this->user->id]);

        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/v1/posts', [
            'content' => 'Instagram Reel via API',
            'channel_ids' => [$account->id],
            'video_url' => 'https://example.com/reel.mp4',
            'scheduled_at' => now()->addDay()->toIso8601String(),
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('posts', [
            'user_id' => $this->user->id,
            'content' => 'Instagram Reel via API',
        ]);
        $this->assertNotNull(Post::where('user_id', $this->user->id)->latest('id')->first()->video_path);
    }

    public function test_instagram_content_length_validation(): void
    {
        $account = SocialAccount::factory()->instagram()->create(['user_id' => $this->user->id]);

        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/v1/posts', [
            'content' => str_repeat('a', 2201),
            'channel_ids' => [$account->id],
            'image_url' => 'https://example.com/image.jpg',
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('errors.content.0', __('Instagram captions cannot exceed 2,200 characters.'));
    }

    public function test_scheduled_at_must_be_in_future(): void
    {
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $this->user->id]);

        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/v1/posts', [
            'content' => 'Test post',
            'channel_ids' => [$account->id],
            'scheduled_at' => now()->subHour()->toIso8601String(),
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('errors.scheduled_at.0', __('Scheduled time must be in the future.'));
    }

    public function test_cannot_use_another_users_channels(): void
    {
        $other = User::factory()->create();
        $otherAccount = SocialAccount::factory()->facebookPage()->create(['user_id' => $other->id]);

        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/v1/posts', [
            'content' => 'Test post',
            'channel_ids' => [$otherAccount->id],
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('errors.channel_ids.0', 'The channel ids field is required.');
    }

    public function test_can_view_own_post(): void
    {
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $this->user->id]);
        $post = Post::factory()->scheduled()->create(['user_id' => $this->user->id]);
        PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
        ]);

        $response = $this->withHeaders($this->apiHeaders())->getJson("/api/v1/posts/{$post->id}");

        $response->assertStatus(200);
        $response->assertJsonPath('data.id', $post->id);
        $response->assertJsonPath('data.status', 'scheduled');
    }

    public function test_cannot_view_another_users_post(): void
    {
        $other = User::factory()->create();
        $post = Post::factory()->create(['user_id' => $other->id]);

        $response = $this->withHeaders($this->apiHeaders())->getJson("/api/v1/posts/{$post->id}");

        $response->assertStatus(404);
    }

    public function test_can_cancel_scheduled_post(): void
    {
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $this->user->id]);
        $post = Post::factory()->scheduled()->create(['user_id' => $this->user->id]);
        PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
        ]);

        $response = $this->withHeaders($this->apiHeaders())->deleteJson("/api/v1/posts/{$post->id}");

        $response->assertStatus(200);
        $response->assertJsonPath('message', __('Post cancelled successfully.'));

        $post->refresh();
        $this->assertEquals(Post::STATUS_CANCELLED, $post->status);
    }

    public function test_cannot_cancel_published_post(): void
    {
        $post = Post::factory()->published()->create(['user_id' => $this->user->id]);

        $response = $this->withHeaders($this->apiHeaders())->deleteJson("/api/v1/posts/{$post->id}");

        $response->assertStatus(422);
        $response->assertJsonPath('message', __('Only scheduled posts can be cancelled.'));
    }

    public function test_cannot_cancel_another_users_post(): void
    {
        $other = User::factory()->create();
        $post = Post::factory()->scheduled()->create(['user_id' => $other->id]);

        $response = $this->withHeaders($this->apiHeaders())->deleteJson("/api/v1/posts/{$post->id}");

        $response->assertStatus(404);
    }

    public function test_content_is_required(): void
    {
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $this->user->id]);

        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/v1/posts', [
            'channel_ids' => [$account->id],
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['content']);
    }

    public function test_channel_ids_required(): void
    {
        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/v1/posts', [
            'content' => 'Test post',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['channel_ids']);
    }

    public function test_publish_now_when_no_scheduled_at(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['id' => '12345_67890', 'permalink_url' => 'https://facebook.com/post/123']),
        ]);

        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $this->user->id]);

        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/v1/posts', [
            'content' => 'Publish now test',
            'channel_ids' => [$account->id],
        ]);

        $response->assertStatus(201);

        $post = Post::where('user_id', $this->user->id)->first();
        $this->assertNull($post->scheduled_at);
    }

    public function test_post_response_includes_channel_status(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['id' => '12345_67890', 'permalink_url' => 'https://facebook.com/post/123']),
        ]);

        $account = SocialAccount::factory()->facebookPage()->create([
            'user_id' => $this->user->id,
            'platform_name' => 'Test Page',
        ]);

        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/v1/posts', [
            'content' => 'Test with channel status',
            'channel_ids' => [$account->id],
        ]);

        $response->assertStatus(201);
        $response->assertJsonStructure([
            'data' => [
                'id',
                'content',
                'status',
                'channels' => [
                    '*' => [
                        'channel_id',
                        'platform',
                        'name',
                        'status',
                    ],
                ],
            ],
        ]);
    }

    public function test_can_create_post_with_first_comment(): void
    {
        Http::fake(function ($request) {
            $url = $request->url();

            if ($request->method() === 'POST' && str_contains($url, '/comments')) {
                return Http::response(['id' => 'comment_api_1']);
            }

            if ($request->method() === 'POST') {
                return Http::response(['id' => '12345_67890']);
            }

            return Http::response(['permalink_url' => 'https://facebook.com/post/123']);
        });

        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $this->user->id]);

        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/v1/posts', [
            'content' => 'Image post without link in caption',
            'channel_ids' => [$account->id],
            'first_comment' => 'https://example.com/article?utm_source=facebook',
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.first_comment', 'https://example.com/article?utm_source=facebook');
        $response->assertJsonPath('data.channels.0.first_comment_id', 'comment_api_1');
        $response->assertJsonPath('data.channels.0.first_comment_error', null);
        $response->assertJsonPath('data.channels.0.status', 'published');

        $this->assertDatabaseHas('posts', [
            'user_id' => $this->user->id,
            'content' => 'Image post without link in caption',
            'first_comment' => 'https://example.com/article?utm_source=facebook',
        ]);
    }

    public function test_first_comment_is_optional_and_nullable(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['id' => '12345_67890', 'permalink_url' => 'https://facebook.com/post/123']),
        ]);

        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $this->user->id]);

        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/v1/posts', [
            'content' => 'Post without first comment',
            'channel_ids' => [$account->id],
            'first_comment' => null,
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.first_comment', null);

        $this->assertDatabaseHas('posts', [
            'user_id' => $this->user->id,
            'content' => 'Post without first comment',
            'first_comment' => null,
        ]);
    }

    public function test_first_comment_rejects_too_long_value(): void
    {
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $this->user->id]);

        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/v1/posts', [
            'content' => 'Too long first comment',
            'channel_ids' => [$account->id],
            'first_comment' => str_repeat('a', 8001),
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['first_comment']);
    }
}
