<?php

namespace Tests\Feature;

use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_view_api_tokens_page(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/settings/api-tokens');

        $response->assertStatus(200);
        $response->assertSee(__('API Tokens'));
    }

    public function test_user_can_create_api_token(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/settings/api-tokens', [
            'name' => 'Test Token',
        ]);

        $response->assertRedirect(route('settings.api-tokens.index'));
        $response->assertSessionHas('newToken');
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('personal_access_tokens', [
            'user_id' => $user->id,
            'name' => 'Test Token',
        ]);
    }

    public function test_user_can_create_api_token_with_expiration(): void
    {
        $user = User::factory()->create();
        $expiresAt = now()->addMonth()->format('Y-m-d');

        $response = $this->actingAs($user)->post('/settings/api-tokens', [
            'name' => 'Expiring Token',
            'expires_at' => $expiresAt,
        ]);

        $response->assertRedirect(route('settings.api-tokens.index'));

        $token = $user->apiTokens()->first();
        $this->assertNotNull($token->expires_at);
        $this->assertEquals($expiresAt, $token->expires_at->format('Y-m-d'));
    }

    public function test_user_can_revoke_own_token(): void
    {
        $user = User::factory()->create();
        $token = PersonalAccessToken::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->delete("/settings/api-tokens/{$token->id}");

        $response->assertRedirect(route('settings.api-tokens.index'));
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->id]);
    }

    public function test_user_cannot_revoke_another_users_token(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $token = PersonalAccessToken::factory()->create(['user_id' => $other->id]);

        $response = $this->actingAs($user)->delete("/settings/api-tokens/{$token->id}");

        $response->assertForbidden();
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $token->id]);
    }

    public function test_token_name_is_required(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/settings/api-tokens', [
            'name' => '',
        ]);

        $response->assertSessionHasErrors(['name']);
    }

    public function test_expired_tokens_are_shown_as_expired(): void
    {
        $user = User::factory()->create();
        PersonalAccessToken::factory()->expired()->create([
            'user_id' => $user->id,
            'name' => 'Expired Test Token',
        ]);

        $response = $this->actingAs($user)->get('/settings/api-tokens');

        $response->assertStatus(200);
        $response->assertSee('Expired Test Token');
        $response->assertSee(__('Expired'));
    }
}
