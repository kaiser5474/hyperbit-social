<?php

namespace Tests\Feature;

use App\Models\PersonalAccessToken;
use App\Models\Post;
use App\Models\PostChannel;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ApiCommentsTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();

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

    protected function publishedFacebookChannel(?User $owner = null): array
    {
        $owner ??= $this->user;
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $owner->id]);
        $post = Post::factory()->published()->create(['user_id' => $owner->id]);
        $postChannel = PostChannel::factory()->published()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
            'platform_post_id' => '111111_222222',
        ]);

        return [$post, $account, $postChannel];
    }

    protected function publishedInstagramChannel(?User $owner = null): array
    {
        $owner ??= $this->user;
        $account = SocialAccount::factory()->instagram()->create(['user_id' => $owner->id]);
        $post = Post::factory()->published()->create(['user_id' => $owner->id]);
        $postChannel = PostChannel::factory()->published()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
            'platform_post_id' => '17841400123456789',
        ]);

        return [$post, $account, $postChannel];
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/posts/1/channels/1/comments')->assertStatus(401);
    }

    public function test_cannot_list_comments_for_another_users_post(): void
    {
        [$post, $account] = $this->publishedFacebookChannel(User::factory()->create());

        $this->withHeaders($this->apiHeaders())
            ->getJson("/api/v1/posts/{$post->id}/channels/{$account->id}/comments")
            ->assertStatus(404)
            ->assertJsonPath('message', 'Post not found.');
    }

    public function test_rejects_unpublished_channel(): void
    {
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $this->user->id]);
        $post = Post::factory()->scheduled()->create(['user_id' => $this->user->id]);
        PostChannel::factory()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
            'status' => PostChannel::STATUS_PENDING,
            'platform_post_id' => null,
        ]);

        $this->withHeaders($this->apiHeaders())
            ->getJson("/api/v1/posts/{$post->id}/channels/{$account->id}/comments")
            ->assertStatus(422);
    }

    public function test_rejects_youtube_channel(): void
    {
        $account = SocialAccount::factory()->youtube()->create(['user_id' => $this->user->id]);
        $post = Post::factory()->published()->create(['user_id' => $this->user->id]);
        PostChannel::factory()->published()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
            'platform_post_id' => 'yt_video_1',
        ]);

        $this->withHeaders($this->apiHeaders())
            ->getJson("/api/v1/posts/{$post->id}/channels/{$account->id}/comments")
            ->assertStatus(422);
    }

    public function test_validates_message_required_when_posting(): void
    {
        [$post, $account] = $this->publishedFacebookChannel();

        $this->withHeaders($this->apiHeaders())
            ->postJson("/api/v1/posts/{$post->id}/channels/{$account->id}/comments", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['message']);
    }

    public function test_lists_facebook_comments_normalized(): void
    {
        [$post, $account] = $this->publishedFacebookChannel();

        Http::fake(function (Request $request) {
            $this->assertSame('GET', $request->method());
            $this->assertStringContainsString('/111111_222222/comments', $request->url());
            $this->assertStringContainsString('from', $request['fields'] ?? '');

            return Http::response([
                'data' => [
                    [
                        'id' => 'c1',
                        'message' => 'Hello FB',
                        'from' => ['id' => 'u1', 'name' => 'Ada'],
                        'created_time' => '2026-12-19T10:00:00+0000',
                        'like_count' => 3,
                        'comment_count' => 1,
                        'comments' => [
                            'data' => [
                                [
                                    'id' => 'c1r1',
                                    'message' => 'Reply',
                                    'from' => ['id' => 'page', 'name' => 'Page'],
                                    'created_time' => '2026-12-19T10:05:00+0000',
                                    'like_count' => 0,
                                ],
                            ],
                        ],
                    ],
                ],
                'paging' => [
                    'cursors' => ['before' => 'b', 'after' => 'a'],
                ],
            ]);
        });

        $response = $this->withHeaders($this->apiHeaders())
            ->getJson("/api/v1/posts/{$post->id}/channels/{$account->id}/comments");

        $response->assertOk();
        $response->assertJsonPath('data.0.id', 'c1');
        $response->assertJsonPath('data.0.message', 'Hello FB');
        $response->assertJsonPath('data.0.author.name', 'Ada');
        $response->assertJsonPath('data.0.platform', 'facebook_page');
        $response->assertJsonPath('data.0.replies.0.id', 'c1r1');
        $response->assertJsonPath('meta.platform_post_id', '111111_222222');
        $response->assertJsonPath('meta.paging.cursors.after', 'a');
    }

    public function test_lists_instagram_comments_normalized(): void
    {
        [$post, $account] = $this->publishedInstagramChannel();

        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'data' => [
                    [
                        'id' => 'igc1',
                        'text' => 'Nice reel',
                        'username' => 'viewer',
                        'timestamp' => '2026-12-19T11:00:00+0000',
                        'like_count' => 1,
                        'replies' => [
                            'data' => [
                                [
                                    'id' => 'igc1r1',
                                    'text' => 'Thanks',
                                    'username' => 'mybrand',
                                    'timestamp' => '2026-12-19T11:01:00+0000',
                                    'like_count' => 0,
                                ],
                            ],
                        ],
                    ],
                ],
            ]),
        ]);

        $response = $this->withHeaders($this->apiHeaders())
            ->getJson("/api/v1/posts/{$post->id}/channels/{$account->id}/comments");

        $response->assertOk();
        $response->assertJsonPath('data.0.id', 'igc1');
        $response->assertJsonPath('data.0.message', 'Nice reel');
        $response->assertJsonPath('data.0.author.username', 'viewer');
        $response->assertJsonPath('data.0.platform', 'instagram_business');
        $response->assertJsonPath('data.0.replies.0.message', 'Thanks');
    }

    public function test_posts_facebook_comment(): void
    {
        [$post, $account] = $this->publishedFacebookChannel();

        Http::fake(function (Request $request) {
            $this->assertSame('POST', $request->method());
            $this->assertStringContainsString('/111111_222222/comments', $request->url());
            $this->assertSame('Great photo!', $request['message']);

            return Http::response(['id' => 'new_fb_comment']);
        });

        $this->withHeaders($this->apiHeaders())
            ->postJson("/api/v1/posts/{$post->id}/channels/{$account->id}/comments", [
                'message' => 'Great photo!',
            ])
            ->assertCreated()
            ->assertJsonPath('data.id', 'new_fb_comment')
            ->assertJsonPath('data.message', 'Great photo!')
            ->assertJsonPath('data.platform', 'facebook_page');
    }

    public function test_posts_instagram_comment(): void
    {
        [$post, $account] = $this->publishedInstagramChannel();

        Http::fake(function (Request $request) {
            $this->assertStringContainsString('/17841400123456789/comments', $request->url());

            return Http::response(['id' => 'new_ig_comment']);
        });

        $this->withHeaders($this->apiHeaders())
            ->postJson("/api/v1/posts/{$post->id}/channels/{$account->id}/comments", [
                'message' => 'Thanks!',
            ])
            ->assertCreated()
            ->assertJsonPath('data.id', 'new_ig_comment');
    }

    public function test_replies_to_facebook_comment(): void
    {
        [$post, $account] = $this->publishedFacebookChannel();

        Http::fake(function (Request $request) {
            $this->assertStringContainsString('/parent_comment/comments', $request->url());

            return Http::response(['id' => 'fb_reply']);
        });

        $this->withHeaders($this->apiHeaders())
            ->postJson("/api/v1/posts/{$post->id}/channels/{$account->id}/comments/parent_comment/replies", [
                'message' => 'Appreciate it',
            ])
            ->assertCreated()
            ->assertJsonPath('data.id', 'fb_reply')
            ->assertJsonPath('data.parent_id', 'parent_comment');
    }

    public function test_replies_to_instagram_comment(): void
    {
        [$post, $account] = $this->publishedInstagramChannel();

        Http::fake(function (Request $request) {
            $this->assertStringContainsString('/ig_parent/replies', $request->url());

            return Http::response(['id' => 'ig_reply']);
        });

        $this->withHeaders($this->apiHeaders())
            ->postJson("/api/v1/posts/{$post->id}/channels/{$account->id}/comments/ig_parent/replies", [
                'message' => 'Thanks!',
            ])
            ->assertCreated()
            ->assertJsonPath('data.id', 'ig_reply')
            ->assertJsonPath('data.parent_id', 'ig_parent');
    }

    public function test_channel_remote_post_list_and_create(): void
    {
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $this->user->id]);

        Http::fake(function (Request $request) {
            if ($request->method() === 'GET') {
                return Http::response([
                    'data' => [
                        [
                            'id' => 'c9',
                            'message' => 'Remote',
                            'from' => ['id' => 'u', 'name' => 'User'],
                            'created_time' => '2026-12-19T12:00:00+0000',
                            'like_count' => 0,
                            'comment_count' => 0,
                        ],
                    ],
                ]);
            }

            return Http::response(['id' => 'c_new']);
        });

        $this->withHeaders($this->apiHeaders())
            ->getJson("/api/v1/channels/{$account->id}/posts/999_888/comments")
            ->assertOk()
            ->assertJsonPath('data.0.id', 'c9')
            ->assertJsonPath('meta.platform_post_id', '999_888');

        $this->withHeaders($this->apiHeaders())
            ->postJson("/api/v1/channels/{$account->id}/posts/999_888/comments", [
                'message' => 'Hello remote',
            ])
            ->assertCreated()
            ->assertJsonPath('data.id', 'c_new');
    }

    public function test_channel_reply_endpoint(): void
    {
        $account = SocialAccount::factory()->instagram()->create(['user_id' => $this->user->id]);

        Http::fake([
            'graph.facebook.com/*' => Http::response(['id' => 'reply_direct']),
        ]);

        $this->withHeaders($this->apiHeaders())
            ->postJson("/api/v1/channels/{$account->id}/comments/igc_99/replies", [
                'message' => 'Direct reply',
            ])
            ->assertCreated()
            ->assertJsonPath('data.id', 'reply_direct');
    }

    public function test_missing_pages_manage_engagement_returns_403(): void
    {
        [$post, $account] = $this->publishedFacebookChannel();

        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'error' => [
                    'message' => '(#200) Requires pages_manage_engagement permission to manage the object',
                    'type' => 'OAuthException',
                    'code' => 200,
                ],
            ], 400),
        ]);

        $this->withHeaders($this->apiHeaders())
            ->postJson("/api/v1/posts/{$post->id}/channels/{$account->id}/comments", [
                'message' => 'Should fail',
            ])
            ->assertStatus(403)
            ->assertJsonPath('error.code', 200)
            ->assertJsonFragment(['message' => __('Facebook Page comment permissions are missing. In Meta for Developers, add pages_manage_engagement to the Facebook Login for Business configuration. Then log out, log in with Facebook again, and reconnect the Page.')]);
    }

    public function test_missing_pages_read_user_content_returns_403(): void
    {
        [$post, $account] = $this->publishedFacebookChannel();

        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'error' => [
                    'message' => '(#200) Requires pages_read_user_content permission',
                    'type' => 'OAuthException',
                    'code' => 200,
                ],
            ], 400),
        ]);

        $this->withHeaders($this->apiHeaders())
            ->getJson("/api/v1/posts/{$post->id}/channels/{$account->id}/comments")
            ->assertStatus(403)
            ->assertJsonPath('error.code', 200);
    }

    public function test_missing_instagram_manage_comments_returns_403(): void
    {
        [$post, $account] = $this->publishedInstagramChannel();

        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'error' => [
                    'message' => '(#200) The permission(s) instagram_manage_comments are not available.',
                    'type' => 'OAuthException',
                    'code' => 200,
                ],
            ], 400),
        ]);

        $this->withHeaders($this->apiHeaders())
            ->getJson("/api/v1/posts/{$post->id}/channels/{$account->id}/comments")
            ->assertStatus(403)
            ->assertJsonFragment(['message' => __('Instagram comment permissions are missing. In Meta for Developers, add instagram_manage_comments to the Facebook Login for Business configuration. Then log out, log in with Facebook again, and reconnect the Instagram account.')]);
    }

    public function test_token_expired_returns_401(): void
    {
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $this->user->id]);

        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'error' => [
                    'message' => '(#190) Error validating access token',
                    'type' => 'OAuthException',
                    'code' => 190,
                    'error_subcode' => 463,
                ],
            ], 400),
        ]);

        $this->withHeaders($this->apiHeaders())
            ->getJson("/api/v1/channels/{$account->id}/posts/1_2/comments")
            ->assertStatus(401);
    }

    public function test_cannot_use_another_users_channel_remote_endpoint(): void
    {
        $account = SocialAccount::factory()->facebookPage()->create([
            'user_id' => User::factory()->create()->id,
        ]);

        $this->withHeaders($this->apiHeaders())
            ->getJson("/api/v1/channels/{$account->id}/posts/1_2/comments")
            ->assertStatus(404);
    }
}
