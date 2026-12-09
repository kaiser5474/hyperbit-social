<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountsPostsLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_cards_link_to_that_accounts_posts(): void
    {
        $user = User::factory()->create();
        $page = SocialAccount::factory()->facebookPage()->create(['user_id' => $user->id]);

        $this->actingAs($user)->get(route('accounts.index'))
            ->assertOk()
            ->assertSee('href="'.route('posts.index', ['account' => $page->id]).'"', false)
            ->assertSee(route('accounts.refresh', $page), false)
            ->assertSee(route('accounts.destroy', $page), false)
            ->assertSee('data-confirm=', false)
            ->assertSee('id="confirm-dialog"', false)
            ->assertDontSee('return confirm(', false);
    }

    public function test_posts_list_filters_by_account(): void
    {
        $user = User::factory()->create();
        $page = SocialAccount::factory()->facebookPage()->create(['user_id' => $user->id, 'platform_name' => 'Pagina Uno']);
        $insta = SocialAccount::factory()->instagram()->create(['user_id' => $user->id]);

        Post::factory()->create(['user_id' => $user->id, 'content' => 'Solo en Facebook'])->channels()->attach($page->id);
        Post::factory()->create(['user_id' => $user->id, 'content' => 'Solo en Instagram'])->channels()->attach($insta->id);

        $this->actingAs($user)->get(route('posts.index', ['account' => $page->id]))
            ->assertOk()
            ->assertSee('Solo en Facebook')
            ->assertDontSee('Solo en Instagram')
            ->assertSee('Pagina Uno')
            ->assertSee(route('posts.index', ['account' => $page->id, 'status' => 'failed']));
    }

    public function test_cannot_filter_by_another_users_account(): void
    {
        $user = User::factory()->create();
        $other = SocialAccount::factory()->facebookPage()->create();

        Post::factory()->create(['user_id' => $user->id, 'content' => 'Mi post']);

        $this->actingAs($user)->get(route('posts.index', ['account' => $other->id]))
            ->assertOk()
            ->assertSee('Mi post');
    }
}
