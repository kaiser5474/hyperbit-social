<?php

namespace Tests\Feature;

use App\Models\PersonalAccessToken;
use App\Models\Post;
use App\Models\PostChannel;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Publishers\FacebookPagePublisher;
use App\Services\Publishers\InstagramPublisher;
use App\Services\Publishers\YouTubePublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AiLabelTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: bool}> */
    public static function labelStates(): array
    {
        return ['labeled' => [true], 'not labeled' => [false]];
    }

    /** @return array<string, array{0: bool, 1: string}> */
    public static function instagramCases(): array
    {
        return [
            'labeled image' => [true, 'image'],
            'labeled reel' => [true, 'video'],
            'unlabeled image' => [false, 'image'],
            'unlabeled reel' => [false, 'video'],
        ];
    }

    protected function postChannel(string $accountState, bool $ai, ?string $media = null): PostChannel
    {
        $user = User::factory()->create();
        $account = SocialAccount::factory()->{$accountState}()->create([
            'user_id' => $user->id,
            'token_expires_at' => now()->addHour(),
        ]);

        $factory = Post::factory();
        $attributes = ['user_id' => $user->id, 'is_ai_generated' => $ai];

        if ($media === 'image') {
            $factory = $factory->withMedia();
        } elseif ($media === 'video') {
            Storage::fake('public');
            Storage::disk('public')->put('posts/videos/ai.mp4', 'video-bytes');
            $factory = $factory->withVideo();
            $attributes['video_path'] = 'posts/videos/ai.mp4';
        }

        return PostChannel::factory()->create([
            'post_id' => $factory->create($attributes)->id,
            'social_account_id' => $account->id,
        ]);
    }

    /** @return array<string, mixed> */
    protected function sentData(callable $matches): array
    {
        $recorded = Http::recorded(fn (Request $request) => $request->method() === 'POST' && $matches($request));
        $this->assertCount(1, $recorded);

        return $recorded->first()[0]->data();
    }

    #[DataProvider('instagramCases')]
    public function test_instagram_container_carries_the_label(bool $ai, string $media): void
    {
        Http::fake([
            '*/media_publish' => Http::response(['id' => 'ig_1']),
            '*/media' => Http::response(['id' => 'container_1']),
            '*container_1*' => Http::response(['status_code' => 'FINISHED']),
            '*' => Http::response(['permalink' => 'https://www.instagram.com/p/x/']),
        ]);

        $result = app(InstagramPublisher::class)->publish($this->postChannel('instagram', $ai, $media));

        $this->assertTrue($result->success);
        $data = $this->sentData(fn (Request $request) => str_ends_with($request->url(), '/media'));
        $this->assertSame($ai ? true : null, $data['is_ai_generated'] ?? null);
    }

    #[DataProvider('labelStates')]
    public function test_facebook_reel_carries_the_label_when_finishing(bool $ai): void
    {
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), '/video_reels') && $request->data()['upload_phase'] === 'start') {
                return Http::response(['video_id' => 'reel_1', 'upload_url' => 'https://rupload.facebook.com/reel_1']);
            }

            return Http::response(['success' => true]);
        });

        $result = app(FacebookPagePublisher::class)->publish($this->postChannel('facebookPage', $ai, 'video'));

        $this->assertTrue($result->success);
        $data = $this->sentData(fn (Request $request) => str_contains($request->url(), '/video_reels')
            && $request->data()['upload_phase'] === 'finish');
        $this->assertSame($ai ? true : null, $data['is_ai_generated'] ?? null);
    }

    #[DataProvider('labelStates')]
    public function test_facebook_feed_post_is_labeled_after_publishing(bool $ai): void
    {
        Http::fake(['*' => Http::response(['id' => '1_2', 'success' => true])]);

        $result = app(FacebookPagePublisher::class)->publish($this->postChannel('facebookPage', $ai));

        $this->assertTrue($result->success);
        $this->assertNull($result->warningMessage);

        $isLabelEdit = fn (Request $request) => $request->url() === 'https://graph.facebook.com/v27.0/1_2'
            && ($request->data()['is_ai_generated'] ?? null) === true;
        $ai ? Http::assertSent($isLabelEdit) : Http::assertNotSent($isLabelEdit);
    }

    public function test_facebook_label_failure_keeps_post_published_with_warning(): void
    {
        Http::fake([
            '*/v27.0/*' => Http::response(['error' => ['message' => 'Not allowed', 'code' => 100]], 400),
            '*' => Http::response(['id' => '1_2']),
        ]);

        $result = app(FacebookPagePublisher::class)->publish($this->postChannel('facebookPage', true));

        $this->assertTrue($result->success);
        $this->assertNotNull($result->warningMessage);
        $this->assertNull($result->firstCommentError);
    }

    #[DataProvider('labelStates')]
    public function test_youtube_upload_discloses_synthetic_media(bool $ai): void
    {
        Http::fake(fn (Request $request) => $request->method() === 'POST'
            ? Http::response([], 200, ['Location' => 'https://www.googleapis.com/upload/youtube/v3/videos?upload_id=ai'])
            : Http::response(['id' => 'yt_1']));

        $result = app(YouTubePublisher::class)->publish($this->postChannel('youtube', $ai, 'video'));

        $this->assertTrue($result->success);
        $data = $this->sentData(fn (Request $request) => str_contains($request->url(), 'uploadType=resumable'));
        $this->assertSame($ai ? true : null, data_get($data, 'status.containsSyntheticMedia'));
    }

    public function test_web_form_saves_and_clears_the_label(): void
    {
        $user = User::factory()->create();
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $user->id]);
        $form = ['content' => 'Hola', 'channels' => [$account->id], 'action' => 'save_draft'];

        $this->actingAs($user)->get(route('posts.create'))->assertOk()->assertSee('name="is_ai_generated"', false);
        $this->post(route('posts.store'), $form + ['is_ai_generated' => '1'])->assertSessionHasNoErrors();

        $post = Post::sole();
        $this->assertTrue($post->is_ai_generated);
        $this->get(route('posts.show', $post))->assertSee(__('Labeled as made with AI'));
        $this->get(route('posts.edit', $post))->assertSee('name="is_ai_generated" value="1" checked', false);

        $this->put(route('posts.update', $post), $form + ['is_ai_generated' => '0'])->assertSessionHasNoErrors();
        $this->assertFalse($post->fresh()->is_ai_generated);
    }

    public function test_api_accepts_the_label_and_keeps_it_when_omitted(): void
    {
        $user = User::factory()->create();
        $token = PersonalAccessToken::generateToken();
        $user->apiTokens()->create(['name' => 'Test', 'token' => PersonalAccessToken::hashToken($token)]);
        $account = SocialAccount::factory()->facebookPage()->create(['user_id' => $user->id]);
        $this->withHeaders(['Authorization' => 'Bearer '.$token]);
        $payload = [
            'content' => 'Hola',
            'channel_ids' => [$account->id],
            'scheduled_at' => now()->addDay()->toIso8601String(),
        ];

        // Multipart clients (curl -F) send the literal string "true".
        $id = $this->post('/api/v1/posts', $payload + ['is_ai_generated' => 'true'])
            ->assertCreated()->assertJsonPath('data.is_ai_generated', true)->json('data.id');

        $this->putJson("/api/v1/posts/{$id}", ['content' => 'Nuevo'])
            ->assertOk()->assertJsonPath('data.is_ai_generated', true);
        $this->putJson("/api/v1/posts/{$id}", ['is_ai_generated' => false])
            ->assertOk()->assertJsonPath('data.is_ai_generated', false);
        $this->postJson('/api/v1/posts', $payload + ['is_ai_generated' => 'maybe'])
            ->assertStatus(422);
    }
}
