<?php

namespace Tests\Feature;

use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountsTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'facebook_token' => 'test_token',
            'facebook_token_expires_at' => now()->addDays(30),
        ]);
    }

    public function test_connecting_facebook_page_creates_social_account(): void
    {
        Http::fake([
            '*graph.facebook.com*/me/accounts*' => Http::response([
                'data' => [
                    [
                        'id' => '123456789',
                        'name' => 'Test Page',
                        'access_token' => 'page_access_token_123',
                        'category' => 'Business',
                        'picture' => ['data' => ['url' => 'https://example.com/pic.jpg']],
                    ],
                ],
            ]),
        ]);

        $response = $this->actingAs($this->user)
            ->post(route('accounts.store'), [
                'accounts' => ['fb_123456789'],
            ]);

        $response->assertRedirect(route('accounts.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('social_accounts', [
            'user_id' => $this->user->id,
            'platform' => SocialAccount::PLATFORM_FACEBOOK_PAGE,
            'platform_id' => '123456789',
            'platform_name' => 'Test Page',
        ]);
    }

    public function test_connecting_instagram_account_creates_social_account(): void
    {
        Http::fake([
            '*graph.facebook.com*/me/accounts*' => Http::response([
                'data' => [
                    [
                        'id' => '123456789',
                        'name' => 'Test Page',
                        'access_token' => 'page_access_token_123',
                        'instagram_business_account' => ['id' => '987654321'],
                    ],
                ],
            ]),
            '*graph.facebook.com*/987654321*' => Http::response([
                'id' => '987654321',
                'username' => 'test_instagram',
                'name' => 'Test Instagram',
                'profile_picture_url' => 'https://example.com/ig_pic.jpg',
            ]),
        ]);

        $response = $this->actingAs($this->user)
            ->post(route('accounts.store'), [
                'accounts' => ['ig_987654321_123456789'],
            ]);

        $response->assertRedirect(route('accounts.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('social_accounts', [
            'user_id' => $this->user->id,
            'platform' => SocialAccount::PLATFORM_INSTAGRAM_BUSINESS,
            'platform_id' => '987654321',
            'platform_username' => 'test_instagram',
            'parent_page_id' => '123456789',
        ]);
    }

    public function test_connecting_multiple_accounts(): void
    {
        Http::fake([
            '*graph.facebook.com*/me/accounts*' => Http::response([
                'data' => [
                    [
                        'id' => '111',
                        'name' => 'Page One',
                        'access_token' => 'token_111',
                    ],
                    [
                        'id' => '222',
                        'name' => 'Page Two',
                        'access_token' => 'token_222',
                    ],
                ],
            ]),
        ]);

        $response = $this->actingAs($this->user)
            ->post(route('accounts.store'), [
                'accounts' => ['fb_111', 'fb_222'],
            ]);

        $response->assertRedirect(route('accounts.index'));
        $response->assertSessionHas('success');

        $this->assertEquals(2, $this->user->socialAccounts()->count());
    }

    public function test_empty_selection_returns_validation_error(): void
    {
        $response = $this->actingAs($this->user)
            ->post(route('accounts.store'), [
                'accounts' => [],
            ]);

        $response->assertSessionHasErrors('accounts');
    }

    public function test_missing_accounts_field_returns_validation_error(): void
    {
        $response = $this->actingAs($this->user)
            ->post(route('accounts.store'), []);

        $response->assertSessionHasErrors('accounts');
    }

    public function test_errors_are_visible_on_page(): void
    {
        $response = $this->actingAs($this->user)
            ->from(route('accounts.connect'))
            ->post(route('accounts.store'), [
                'accounts' => [],
            ]);

        $response->assertRedirect(route('accounts.connect'));
        $response->assertSessionHasErrors('accounts');
    }

    public function test_expired_token_redirects_to_facebook_auth(): void
    {
        $this->user->update([
            'facebook_token_expires_at' => now()->subDays(1),
        ]);

        Http::fake();

        $response = $this->actingAs($this->user)
            ->post(route('accounts.store'), [
                'accounts' => ['fb_123'],
            ]);

        $response->assertRedirect(route('auth.facebook'));
        $response->assertSessionHas('info');
    }

    public function test_invalid_page_id_is_skipped(): void
    {
        Http::fake([
            '*graph.facebook.com*/me/accounts*' => Http::response([
                'data' => [
                    [
                        'id' => '123456789',
                        'name' => 'Test Page',
                        'access_token' => 'page_access_token_123',
                    ],
                ],
            ]),
        ]);

        $response = $this->actingAs($this->user)
            ->post(route('accounts.store'), [
                'accounts' => ['fb_nonexistent', 'fb_123456789'],
            ]);

        $response->assertRedirect(route('accounts.index'));

        $this->assertEquals(1, $this->user->socialAccounts()->count());
        $this->assertDatabaseHas('social_accounts', [
            'platform_id' => '123456789',
        ]);
    }

    public function test_updating_existing_account_refreshes_token(): void
    {
        $account = SocialAccount::factory()->create([
            'user_id' => $this->user->id,
            'platform' => SocialAccount::PLATFORM_FACEBOOK_PAGE,
            'platform_id' => '123456789',
            'access_token' => 'old_token',
        ]);

        Http::fake([
            '*graph.facebook.com*/me/accounts*' => Http::response([
                'data' => [
                    [
                        'id' => '123456789',
                        'name' => 'Updated Page Name',
                        'access_token' => 'new_token',
                    ],
                ],
            ]),
        ]);

        $response = $this->actingAs($this->user)
            ->post(route('accounts.store'), [
                'accounts' => ['fb_123456789'],
            ]);

        $response->assertRedirect(route('accounts.index'));

        $account->refresh();
        $this->assertEquals('Updated Page Name', $account->platform_name);
    }

    public function test_page_without_access_token_is_skipped_without_server_error(): void
    {
        Http::fake([
            '*graph.facebook.com*/me/accounts*' => Http::response([
                'data' => [
                    [
                        'id' => '111',
                        'name' => 'No Token Page',
                        'picture' => ['data' => ['url' => 'https://example.com/pic.jpg']],
                    ],
                    [
                        'id' => '222',
                        'name' => 'Token Page',
                        'access_token' => 'page_access_token_222',
                    ],
                ],
            ]),
        ]);

        $response = $this->actingAs($this->user)
            ->post(route('accounts.store'), [
                'accounts' => ['fb_111', 'fb_222'],
            ]);

        $response->assertRedirect(route('accounts.index'));
        $this->assertEquals(1, $this->user->socialAccounts()->count());
        $this->assertDatabaseHas('social_accounts', [
            'platform_id' => '222',
        ]);
        $this->assertDatabaseMissing('social_accounts', [
            'platform_id' => '111',
        ]);
    }

    public function test_connecting_only_pages_without_tokens_returns_friendly_error(): void
    {
        Http::fake([
            '*graph.facebook.com*/me/accounts*' => Http::response([
                'data' => [
                    [
                        'id' => '111',
                        'name' => 'No Token Page',
                    ],
                ],
            ]),
        ]);

        $response = $this->actingAs($this->user)
            ->from(route('accounts.connect'))
            ->post(route('accounts.store'), [
                'accounts' => ['fb_111'],
            ]);

        $response->assertRedirect(route('accounts.connect'));
        $response->assertSessionHas('error');
        $this->assertEquals(0, $this->user->socialAccounts()->count());
    }

    public function test_long_facebook_avatar_url_is_stored(): void
    {
        $longUrl = 'https://scontent-iad3-1.xx.fbcdn.net/v/t39.30808-1/'
            .str_repeat('a', 180)
            .'.jpg?stp=dst-jpg_s200x200&_nc_cat=1&ccb=1-7&oh='
            .str_repeat('b', 80)
            .'&oe=65ABCDEF';

        $this->assertGreaterThan(255, strlen($longUrl));

        Http::fake([
            '*graph.facebook.com*/me/accounts*' => Http::response([
                'data' => [
                    [
                        'id' => '123456789',
                        'name' => 'Test Page',
                        'access_token' => 'page_access_token_123',
                        'picture' => ['data' => ['url' => $longUrl]],
                    ],
                ],
            ]),
        ]);

        $response = $this->actingAs($this->user)
            ->post(route('accounts.store'), [
                'accounts' => ['fb_123456789'],
            ]);

        $response->assertRedirect(route('accounts.index'));

        $account = $this->user->socialAccounts()->first();
        $this->assertNotNull($account);
        $this->assertSame($longUrl, $account->avatar_url);
    }

    public function test_graph_api_connection_failure_does_not_500(): void
    {
        Http::fake(function () {
            throw new ConnectionException('Connection timed out');
        });

        $response = $this->actingAs($this->user)
            ->from(route('accounts.connect'))
            ->post(route('accounts.store'), [
                'accounts' => ['fb_123'],
            ]);

        $response->assertRedirect(route('accounts.connect'));
        $response->assertSessionHas('error');
    }

    public function test_graph_api_html_error_does_not_500(): void
    {
        Http::fake([
            '*graph.facebook.com*' => Http::response('<html>Bad Gateway</html>', 502),
        ]);

        $response = $this->actingAs($this->user)
            ->post(route('accounts.store'), [
                'accounts' => ['fb_123'],
            ]);

        $response->assertRedirect(route('accounts.connect'));
        $response->assertSessionHas('error');
    }

    public function test_graph_api_string_error_codes_do_not_500(): void
    {
        Http::fake([
            '*graph.facebook.com*' => Http::response([
                'error' => [
                    'message' => 'Invalid OAuth access token.',
                    'type' => 'OAuthException',
                    'code' => '190',
                    'error_subcode' => '463',
                ],
            ], 400),
        ]);

        $response = $this->actingAs($this->user)
            ->post(route('accounts.store'), [
                'accounts' => ['fb_123'],
            ]);

        $response->assertRedirect(route('accounts.connect'));
        $response->assertSessionHas('error');
    }

    public function test_refresh_facebook_page_token(): void
    {
        $account = SocialAccount::factory()->facebookPage()->create([
            'user_id' => $this->user->id,
            'platform_id' => '123456789',
            'access_token' => 'old_token',
        ]);

        Http::fake([
            '*graph.facebook.com*/123456789*' => Http::response([
                'access_token' => 'new_refreshed_token',
            ]),
        ]);

        $response = $this->actingAs($this->user)
            ->post(route('accounts.refresh', $account));

        $response->assertRedirect(route('accounts.index'));
        $response->assertSessionHas('success');
    }

    public function test_refresh_instagram_account_token(): void
    {
        $account = SocialAccount::factory()->instagram()->create([
            'user_id' => $this->user->id,
            'platform_id' => '987654321',
            'parent_page_id' => '123456789',
            'access_token' => 'old_ig_token',
        ]);

        Http::fake([
            '*graph.facebook.com*/123456789*' => Http::response([
                'access_token' => 'new_refreshed_page_token',
            ]),
        ]);

        $response = $this->actingAs($this->user)
            ->post(route('accounts.refresh', $account));

        $response->assertRedirect(route('accounts.index'));
        $response->assertSessionHas('success');
    }

    public function test_refresh_instagram_without_parent_page_fails(): void
    {
        $account = SocialAccount::factory()->instagram()->create([
            'user_id' => $this->user->id,
            'platform_id' => '987654321',
            'parent_page_id' => null,
        ]);

        $response = $this->actingAs($this->user)
            ->post(route('accounts.refresh', $account));

        $response->assertRedirect(route('accounts.index'));
        $response->assertSessionHas('error');
        $errorMessage = strtolower(session('error'));
        $this->assertTrue(
            str_contains($errorMessage, 'facebook page') || str_contains($errorMessage, 'página de facebook')
        );
    }

    public function test_refresh_youtube_token_successfully(): void
    {
        config([
            'google.client_id' => 'test-client-id',
            'google.client_secret' => 'test-client-secret',
        ]);

        $account = SocialAccount::factory()->youtube()->create([
            'user_id' => $this->user->id,
            'access_token' => 'old-access-token',
            'refresh_token' => 'valid-refresh-token',
            'token_expires_at' => now()->subMinute(),
        ]);

        Http::fake([
            '*oauth2.googleapis.com/token*' => Http::response([
                'access_token' => 'new-youtube-access-token',
                'expires_in' => 3600,
            ]),
        ]);

        $response = $this->actingAs($this->user)
            ->post(route('accounts.refresh', $account));

        $response->assertRedirect(route('accounts.index'));
        $response->assertSessionHas('success');

        $account->refresh();
        $this->assertSame('new-youtube-access-token', $account->access_token);
        $this->assertNull($account->last_error);
    }

    public function test_refresh_youtube_invalid_grant_redirects_to_google_oauth(): void
    {
        config([
            'google.client_id' => 'test-client-id',
            'google.client_secret' => 'test-client-secret',
        ]);

        $account = SocialAccount::factory()->youtube()->create([
            'user_id' => $this->user->id,
            'access_token' => 'old-access-token',
            'refresh_token' => 'revoked-refresh-token',
            'token_expires_at' => now()->subMinute(),
            'last_error' => null,
        ]);

        Http::fake([
            '*oauth2.googleapis.com/token*' => Http::response([
                'error' => 'invalid_grant',
                'error_description' => 'Token has been expired or revoked.',
            ], 400),
        ]);

        $response = $this->actingAs($this->user)
            ->post(route('accounts.refresh', $account));

        $response->assertRedirect(route('auth.google'));
        $response->assertSessionHas('info');

        $account->refresh();
        $this->assertNull($account->last_error);
    }

    public function test_refresh_youtube_without_refresh_token_redirects_to_google_oauth(): void
    {
        $account = SocialAccount::factory()->youtube()->create([
            'user_id' => $this->user->id,
            'refresh_token' => null,
            'token_expires_at' => now()->subMinute(),
        ]);

        $response = $this->actingAs($this->user)
            ->post(route('accounts.refresh', $account));

        $response->assertRedirect(route('auth.google'));
        $response->assertSessionHas('info');
    }

    public function test_refresh_youtube_non_auth_error_stays_on_accounts_index(): void
    {
        config([
            'google.client_id' => 'test-client-id',
            'google.client_secret' => 'test-client-secret',
        ]);

        $account = SocialAccount::factory()->youtube()->create([
            'user_id' => $this->user->id,
            'access_token' => 'old-access-token',
            'refresh_token' => 'valid-refresh-token',
            'token_expires_at' => now()->subMinute(),
        ]);

        Http::fake([
            '*oauth2.googleapis.com/token*' => Http::response([
                'error' => 'server_error',
                'error_description' => 'Internal server error',
            ], 500),
        ]);

        $response = $this->actingAs($this->user)
            ->post(route('accounts.refresh', $account));

        $response->assertRedirect(route('accounts.index'));
        $response->assertSessionHas('error');
        $response->assertSessionMissing('info');

        $account->refresh();
        $this->assertNotNull($account->last_error);
    }

    public function test_connect_page_shows_separated_facebook_and_instagram_sections(): void
    {
        Http::fake([
            '*graph.facebook.com*/me/accounts*' => Http::response([
                'data' => [
                    [
                        'id' => '123456789',
                        'name' => 'Test Page',
                        'access_token' => 'page_access_token_123',
                        'category' => 'Business',
                        'instagram_business_account' => ['id' => '987654321'],
                    ],
                ],
            ]),
            '*graph.facebook.com*/987654321*' => Http::response([
                'id' => '987654321',
                'username' => 'test_instagram',
                'name' => 'Test Instagram',
            ]),
        ]);

        $response = $this->actingAs($this->user)
            ->get(route('accounts.connect'));

        $response->assertOk();
        $response->assertSee(__('Facebook Pages'));
        $response->assertSee(__('Instagram Accounts'));
        $response->assertSee('Test Page');
        $response->assertSee('@test_instagram');
        $response->assertSee(__('Linked to'));
    }

    public function test_connect_page_shows_already_connected_badge_for_connected_accounts(): void
    {
        SocialAccount::factory()->facebookPage()->create([
            'user_id' => $this->user->id,
            'platform_id' => '123456789',
        ]);

        Http::fake([
            '*graph.facebook.com*/me/accounts*' => Http::response([
                'data' => [
                    [
                        'id' => '123456789',
                        'name' => 'Test Page',
                        'access_token' => 'page_access_token_123',
                    ],
                ],
            ]),
        ]);

        $response = $this->actingAs($this->user)
            ->get(route('accounts.connect'));

        $response->assertOk();
        $response->assertSee(__('Already connected'));
    }

    public function test_connected_accounts_checkbox_is_disabled(): void
    {
        SocialAccount::factory()->facebookPage()->create([
            'user_id' => $this->user->id,
            'platform_id' => '123456789',
        ]);

        Http::fake([
            '*graph.facebook.com*/me/accounts*' => Http::response([
                'data' => [
                    [
                        'id' => '123456789',
                        'name' => 'Test Page',
                        'access_token' => 'page_access_token_123',
                    ],
                ],
            ]),
        ]);

        $response = $this->actingAs($this->user)
            ->get(route('accounts.connect'));

        $response->assertOk();
        $response->assertSee('disabled', false);
        $response->assertSee('opacity-60', false);
    }

    public function test_account_avatar_fallback_route_serves_avatar(): void
    {
        $account = SocialAccount::factory()->facebookPage()->create([
            'user_id' => $this->user->id,
            'local_avatar_path' => 'avatars/test.jpg',
        ]);

        Storage::disk('public')->put('avatars/test.jpg', 'fake-image-content');

        $response = $this->get(route('avatars.show', ['path' => 'test.jpg']));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'image/jpeg');

        Storage::disk('public')->delete('avatars/test.jpg');
    }

    public function test_avatar_route_returns_404_for_missing_file(): void
    {
        $response = $this->get(route('avatars.show', ['path' => 'nonexistent.jpg']));

        $response->assertNotFound();
    }

    public function test_social_account_get_effective_avatar_url_uses_local_path(): void
    {
        $account = SocialAccount::factory()->facebookPage()->create([
            'user_id' => $this->user->id,
            'avatar_url' => 'https://example.com/remote.jpg',
            'local_avatar_path' => 'avatars/local.jpg',
        ]);

        $effectiveUrl = $account->getEffectiveAvatarUrl();

        $this->assertStringContainsString('avatars/local.jpg', $effectiveUrl);
    }

    public function test_social_account_get_effective_avatar_url_falls_back_to_remote(): void
    {
        $account = SocialAccount::factory()->facebookPage()->create([
            'user_id' => $this->user->id,
            'avatar_url' => 'https://example.com/remote.jpg',
            'local_avatar_path' => null,
        ]);

        $effectiveUrl = $account->getEffectiveAvatarUrl();

        $this->assertEquals('https://example.com/remote.jpg', $effectiveUrl);
    }

    public function test_social_account_get_initials(): void
    {
        $account = SocialAccount::factory()->facebookPage()->create([
            'user_id' => $this->user->id,
            'platform_name' => 'Test Page Name',
        ]);

        $initials = $account->getInitials();

        $this->assertEquals('TP', $initials);
    }
}
