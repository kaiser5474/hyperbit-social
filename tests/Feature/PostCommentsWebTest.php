<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\PostChannel;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PostCommentsWebTest extends TestCase
{
    use RefreshDatabase;

    public function test_show_page_includes_comments_section_for_published_meta_channels(): void
    {
        $user = User::factory()->create();
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $user->id]);
        $post = Post::factory()->published()->create(['user_id' => $user->id]);
        PostChannel::factory()->published()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
            'platform_post_id' => '111_222',
        ]);

        $this->actingAs($user)
            ->get(route('posts.show', $post))
            ->assertOk()
            ->assertSee(__('Comments'), false)
            ->assertSee(__('Refresh comments'), false);
    }

    public function test_web_lists_and_posts_comments(): void
    {
        $user = User::factory()->create();
        $account = SocialAccount::factory()->instagram()->create(['user_id' => $user->id]);
        $post = Post::factory()->published()->create(['user_id' => $user->id]);
        PostChannel::factory()->published()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
            'platform_post_id' => '17841400999',
        ]);

        Http::fake([
            'graph.facebook.com/*comments*' => Http::sequence()
                ->push([
                    'data' => [
                        [
                            'id' => 'ig1',
                            'text' => 'Hi',
                            'username' => 'fan',
                            'timestamp' => '2026-12-19T10:00:00+0000',
                            'like_count' => 0,
                        ],
                    ],
                ])
                ->push(['id' => 'ig_new']),
        ]);

        $this->actingAs($user)
            ->getJson(route('posts.comments.index', [$post, $account]))
            ->assertOk()
            ->assertJsonPath('data.0.id', 'ig1')
            ->assertJsonPath('data.0.message', 'Hi');

        $this->actingAs($user)
            ->postJson(route('posts.comments.store', [$post, $account]), [
                'message' => 'Welcome!',
            ])
            ->assertCreated()
            ->assertJsonPath('data.id', 'ig_new');
    }

    public function test_web_comments_authorize_post_ownership(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $owner->id]);
        $post = Post::factory()->published()->create(['user_id' => $owner->id]);
        PostChannel::factory()->published()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
            'platform_post_id' => '1_2',
        ]);

        $this->actingAs($other)
            ->getJson(route('posts.comments.index', [$post, $account]))
            ->assertForbidden();
    }
}
