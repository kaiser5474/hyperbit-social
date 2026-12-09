<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CalendarDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_calendar_events_carry_status_and_channels(): void
    {
        $user = User::factory()->create();
        $page = SocialAccount::factory()->facebookPage()->create(['user_id' => $user->id, 'platform_name' => 'Mujeres FB']);

        $scheduled = Post::factory()->scheduled()->create(['user_id' => $user->id, 'content' => 'Post programado']);
        $scheduled->channels()->attach($page->id, ['status' => 'pending']);

        $failed = Post::factory()->create([
            'user_id' => $user->id,
            'status' => Post::STATUS_FAILED,
            'scheduled_at' => now()->subDay(),
            'content' => 'Post fallido',
        ]);
        $failed->channels()->attach($page->id, ['status' => 'failed']);

        Post::factory()->create(['user_id' => $user->id, 'status' => Post::STATUS_CANCELLED, 'scheduled_at' => now()]);

        $response = $this->actingAs($user)->get(route('calendar'));

        $response->assertOk();
        $events = collect($response->viewData('posts'));

        $this->assertCount(2, $events);

        $event = $events->firstWhere('id', $scheduled->id);
        $this->assertSame('scheduled', $event['extendedProps']['status']);
        $this->assertContains('hb-status-scheduled', $event['classNames']);
        $this->assertSame('facebook_page', $event['extendedProps']['channels'][0]['platform']);
        $this->assertSame('Mujeres FB', $event['extendedProps']['channels'][0]['name']);

        $this->assertSame('failed', $events->firstWhere('id', $failed->id)['extendedProps']['status']);
        $response->assertSee('Mujeres FB');
    }

    public function test_dashboard_stat_cards_link_to_filtered_lists(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('href="'.route('accounts.index').'"', false)
            ->assertSee('href="'.route('posts.index', ['status' => 'scheduled']).'"', false)
            ->assertSee('href="'.route('posts.index', ['status' => 'published']).'"', false)
            ->assertSee('href="'.route('posts.index', ['status' => 'failed']).'"', false);
    }
}
