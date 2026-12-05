<?php

namespace Tests\Feature;

use App\Models\PersonalAccessToken;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_requires_authentication(): void
    {
        $response = $this->getJson('/api/v1/channels');

        $response->assertStatus(401);
        $response->assertJson(['message' => 'Unauthenticated.']);
    }

    public function test_api_rejects_invalid_token(): void
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer invalid-token',
        ])->getJson('/api/v1/channels');

        $response->assertStatus(401);
        $response->assertJson(['message' => 'Invalid token.']);
    }

    public function test_api_rejects_expired_token(): void
    {
        $user = User::factory()->create();
        $plainToken = PersonalAccessToken::generateToken();

        $user->apiTokens()->create([
            'name' => 'Expired Token',
            'token' => PersonalAccessToken::hashToken($plainToken),
            'expires_at' => now()->subDay(),
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$plainToken,
        ])->getJson('/api/v1/channels');

        $response->assertStatus(401);
        $response->assertJson(['message' => 'Token expired.']);
    }

    public function test_api_accepts_valid_token(): void
    {
        $user = User::factory()->create();
        $plainToken = PersonalAccessToken::generateToken();

        $user->apiTokens()->create([
            'name' => 'Valid Token',
            'token' => PersonalAccessToken::hashToken($plainToken),
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$plainToken,
        ])->getJson('/api/v1/channels');

        $response->assertStatus(200);
    }

    public function test_api_updates_last_used_at(): void
    {
        $user = User::factory()->create();
        $plainToken = PersonalAccessToken::generateToken();

        $token = $user->apiTokens()->create([
            'name' => 'Test Token',
            'token' => PersonalAccessToken::hashToken($plainToken),
        ]);

        $this->assertNull($token->last_used_at);

        $this->withHeaders([
            'Authorization' => 'Bearer '.$plainToken,
        ])->getJson('/api/v1/channels');

        $token->refresh();
        $this->assertNotNull($token->last_used_at);
    }

    public function test_api_returns_user_channels(): void
    {
        $user = User::factory()->create();
        $plainToken = PersonalAccessToken::generateToken();

        $user->apiTokens()->create([
            'name' => 'Test Token',
            'token' => PersonalAccessToken::hashToken($plainToken),
        ]);

        SocialAccount::factory()->facebookPage()->create([
            'user_id' => $user->id,
            'platform_name' => 'My Facebook Page',
            'platform_username' => 'myfbpage',
        ]);

        SocialAccount::factory()->instagram()->create([
            'user_id' => $user->id,
            'platform_name' => 'My Instagram',
            'platform_username' => 'myinsta',
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$plainToken,
        ])->getJson('/api/v1/channels');

        $response->assertStatus(200);
        $response->assertJsonCount(2, 'data');
        $response->assertJsonFragment(['platform' => 'facebook_page']);
        $response->assertJsonFragment(['platform' => 'instagram_business']);
    }

    public function test_api_does_not_return_other_users_channels(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $plainToken = PersonalAccessToken::generateToken();

        $user->apiTokens()->create([
            'name' => 'Test Token',
            'token' => PersonalAccessToken::hashToken($plainToken),
        ]);

        SocialAccount::factory()->facebookPage()->create([
            'user_id' => $user->id,
            'platform_name' => 'My Page',
        ]);

        SocialAccount::factory()->facebookPage()->create([
            'user_id' => $other->id,
            'platform_name' => 'Other Page',
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$plainToken,
        ])->getJson('/api/v1/channels');

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonFragment(['name' => 'My Page']);
        $response->assertJsonMissing(['name' => 'Other Page']);
    }
}
