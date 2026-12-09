<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PostsFiltersTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected SocialAccount $page;

    protected SocialAccount $youtube;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['timezone' => 'America/New_York']);
        $this->page = SocialAccount::factory()->facebookPage()->create(['user_id' => $this->user->id, 'platform_name' => 'Pagina FB']);
        $this->youtube = SocialAccount::factory()->youtube()->create(['user_id' => $this->user->id, 'platform_name' => 'Canal YT']);

        $old = Post::factory()->published()->create([
            'user_id' => $this->user->id,
            'content' => 'Receta de pernil asado',
            'published_at' => '2026-12-01 15:00:00',
            'media_path' => 'posts/pernil.jpg',
            'video_path' => null,
        ]);
        $old->channels()->attach($this->page->id, ['status' => 'published', 'permalink' => 'https://facebook.com/p/123']);

        $new = Post::factory()->scheduled()->create([
            'user_id' => $this->user->id,
            'content' => 'Short de Lucia Caminos',
            'scheduled_at' => '2026-12-10 01:30:00',
            'media_path' => null,
            'video_path' => 'videos/lucia.mp4',
        ]);
        $new->channels()->attach($this->youtube->id, ['status' => 'pending']);
    }

    protected function list(array $query)
    {
        return $this->actingAs($this->user)->get(route('posts.index', $query))->assertOk();
    }

    public function test_shows_accounts_status_and_permalink_per_channel(): void
    {
        $this->list([])
            ->assertSee('Pagina FB')
            ->assertSee('Canal YT')
            ->assertSee('https://facebook.com/p/123', false)
            ->assertSee(__('Channel: published'))
            ->assertSee(__('Channel: pending'));
    }

    public function test_filters_by_network_search_media_and_dates(): void
    {
        $this->list(['platform' => 'youtube'])->assertSee('Short de Lucia')->assertDontSee('Receta de pernil');
        $this->list(['q' => 'pernil'])->assertSee('Receta de pernil')->assertDontSee('Short de Lucia');
        $this->list(['media' => 'video'])->assertSee('Short de Lucia')->assertDontSee('Receta de pernil');
        $this->list(['media' => 'image'])->assertSee('Receta de pernil')->assertDontSee('Short de Lucia');

        // 2026-12-10 01:30 UTC is still Dec 9 in New York, the user's timezone.
        $this->list(['from' => '2026-12-09', 'to' => '2026-12-09'])->assertSee('Short de Lucia')->assertDontSee('Receta de pernil');
        $this->list(['to' => '2026-12-05'])->assertSee('Receta de pernil')->assertDontSee('Short de Lucia');
        $this->list(['from' => 'not-a-date'])->assertSee('Receta de pernil')->assertSee('Short de Lucia');
    }

    public function test_sorts_by_post_date(): void
    {
        $this->list([])->assertSeeInOrder(['Short de Lucia', 'Receta de pernil']);
        $this->list(['sort' => 'oldest'])->assertSeeInOrder(['Receta de pernil', 'Short de Lucia']);
    }

    public function test_search_treats_wildcards_literally(): void
    {
        $this->list(['q' => '%'])->assertDontSee('Receta de pernil')->assertSee(__('No posts match these filters'));
    }
}
