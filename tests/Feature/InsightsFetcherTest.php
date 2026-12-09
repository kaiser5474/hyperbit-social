<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\PostChannel;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Insights\InsightsFetcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InsightsFetcherTest extends TestCase
{
    use RefreshDatabase;

    public function test_fetches_facebook_page_insights(): void
    {
        Http::fake(function (Request $request) {
            $url = $request->url();

            if (str_contains($url, '/insights')) {
                return Http::response([
                    'data' => [
                        ['name' => 'post_media_view', 'values' => [['value' => 500]]],
                        ['name' => 'post_total_media_view_unique', 'values' => [['value' => 320]]],
                    ],
                ]);
            }

            return Http::response([
                'reactions' => ['summary' => ['total_count' => 42]],
                'comments' => ['summary' => ['total_count' => 7]],
                'shares' => ['count' => 3],
            ]);
        });

        $user = User::factory()->create();
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $user->id]);
        $post = Post::factory()->published()->create(['user_id' => $user->id]);
        $channel = PostChannel::factory()->published()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
            'platform_post_id' => '111_222',
        ]);

        app(InsightsFetcher::class)->refreshChannel($channel);

        $channel->refresh();
        $this->assertSame(320, $channel->insights_reach);
        $this->assertSame(500, $channel->insights_views);
        $this->assertSame(42, $channel->insights_likes);
        $this->assertSame(7, $channel->insights_comments);
        $this->assertSame(3, $channel->insights_shares);
        $this->assertNotNull($channel->insights_fetched_at);
        $this->assertNull($channel->insights_error);
    }

    public function test_fetches_instagram_media_insights(): void
    {
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), '/insights')) {
                return Http::response([
                    'data' => [
                        ['name' => 'reach', 'values' => [['value' => 210]]],
                        ['name' => 'views', 'values' => [['value' => 890]]],
                        ['name' => 'likes', 'values' => [['value' => 55]]],
                        ['name' => 'comments', 'values' => [['value' => 9]]],
                    ],
                ]);
            }

            return Http::response(['like_count' => 55, 'comments_count' => 9]);
        });

        $user = User::factory()->create();
        $account = SocialAccount::factory()->instagram()->create(['user_id' => $user->id]);
        $post = Post::factory()->published()->withMedia()->create(['user_id' => $user->id]);
        $channel = PostChannel::factory()->published()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
            'platform_post_id' => 'ig_media_1',
        ]);

        app(InsightsFetcher::class)->refreshChannel($channel);

        $channel->refresh();
        $this->assertSame(210, $channel->insights_reach);
        $this->assertSame(890, $channel->insights_views);
        $this->assertSame(55, $channel->insights_likes);
        $this->assertSame(9, $channel->insights_comments);
        $this->assertNull($channel->insights_error);
    }

    public function test_stores_friendly_error_on_permission_failure(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'error' => [
                    'message' => '(#200) Requires read_insights permission',
                    'code' => 200,
                    'type' => 'OAuthException',
                ],
            ], 403),
        ]);

        $user = User::factory()->create();
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $user->id]);
        $post = Post::factory()->published()->create(['user_id' => $user->id]);
        $channel = PostChannel::factory()->published()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
            'platform_post_id' => '111_222',
        ]);

        app(InsightsFetcher::class)->refreshChannel($channel);

        $channel->refresh();
        $this->assertNotNull($channel->insights_error);
        $this->assertNotNull($channel->insights_fetched_at);
        $this->assertStringContainsString('read_insights', $channel->insights_error);
        $this->assertStringContainsString('(#200) Requires read_insights permission', $channel->insights_error);
    }

    public function test_keeps_facebook_engagement_when_insights_permission_is_missing(): void
    {
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), '/insights')) {
                return Http::response([
                    'error' => [
                        'message' => '(#10) Application does not have permission for this action',
                        'type' => 'OAuthException',
                        'code' => 10,
                    ],
                ], 403);
            }

            return Http::response([
                'reactions' => ['summary' => ['total_count' => 12]],
                'comments' => ['summary' => ['total_count' => 2]],
                'shares' => ['count' => 1],
            ]);
        });

        $user = User::factory()->create();
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $user->id]);
        $post = Post::factory()->published()->create(['user_id' => $user->id]);
        $channel = PostChannel::factory()->published()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
            'platform_post_id' => '111_222',
        ]);

        app(InsightsFetcher::class)->refreshChannel($channel);

        $channel->refresh();
        $this->assertNull($channel->insights_reach);
        $this->assertNull($channel->insights_views);
        $this->assertSame(12, $channel->insights_likes);
        $this->assertSame(2, $channel->insights_comments);
        $this->assertSame(1, $channel->insights_shares);
        $this->assertTrue($channel->hasAnyInsightValue());
        $this->assertStringContainsString('read_insights', (string) $channel->insights_error);
        $this->assertStringContainsString('Application does not have permission', (string) $channel->insights_error);
    }

    public function test_skips_fresh_cache_unless_forced(): void
    {
        Http::fake();

        $user = User::factory()->create();
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $user->id]);
        $post = Post::factory()->published()->create(['user_id' => $user->id]);
        $channel = PostChannel::factory()->published()->withInsights()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
            'insights_fetched_at' => now()->subMinutes(10),
        ]);

        app(InsightsFetcher::class)->refreshPost($post, force: false);

        Http::assertNothingSent();
        $this->assertSame(1200, $channel->fresh()->insights_reach);
    }

    public function test_falls_back_to_post_media_view_when_unique_metric_is_invalid(): void
    {
        $insightsCalls = 0;

        Http::fake(function (Request $request) use (&$insightsCalls) {
            if (str_contains($request->url(), '/insights')) {
                $insightsCalls++;
                $metric = (string) $request['metric'];

                if (str_contains($metric, 'post_total_media_view_unique')) {
                    return Http::response([
                        'error' => [
                            'message' => '(#100) The value must be a valid insights metric',
                            'type' => 'OAuthException',
                            'code' => 100,
                        ],
                    ], 400);
                }

                return Http::response([
                    'data' => [
                        ['name' => 'post_media_view', 'values' => [['value' => 500]]],
                    ],
                ]);
            }

            return Http::response([
                'reactions' => ['summary' => ['total_count' => 4]],
                'comments' => ['summary' => ['total_count' => 1]],
                'shares' => ['count' => 0],
            ]);
        });

        $user = User::factory()->create();
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $user->id]);
        $post = Post::factory()->published()->create(['user_id' => $user->id]);
        $channel = PostChannel::factory()->published()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
            'platform_post_id' => '111_222',
        ]);

        app(InsightsFetcher::class)->refreshChannel($channel);

        $channel->refresh();
        $this->assertSame(2, $insightsCalls);
        $this->assertNull($channel->insights_reach);
        $this->assertSame(500, $channel->insights_views);
        $this->assertNull($channel->insights_error);
    }

    public function test_stores_generic_metrics_error_instead_of_permission_denied(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'error' => [
                    'message' => '(#100) The value must be a valid insights metric',
                    'type' => 'OAuthException',
                    'code' => 100,
                ],
            ], 400),
        ]);

        $user = User::factory()->create();
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $user->id]);
        $post = Post::factory()->published()->create(['user_id' => $user->id]);
        $channel = PostChannel::factory()->published()->create([
            'post_id' => $post->id,
            'social_account_id' => $account->id,
            'platform_post_id' => '111_222',
        ]);

        app(InsightsFetcher::class)->refreshChannel($channel);

        $channel->refresh();
        $this->assertNotNull($channel->insights_error);
        $error = strtolower((string) $channel->insights_error);
        $this->assertFalse(str_contains($error, 'permission denied') || str_contains($error, 'permiso denegado'));
        $this->assertTrue(str_contains($error, 'metrics') || str_contains($error, 'métricas') || str_contains($error, 'metricas'));
    }
}
