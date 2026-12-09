<?php

namespace Tests\Feature;

use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Services\Deploy\DeployState;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class PostPullDeployTest extends TestCase
{
    use RefreshDatabase;

    protected string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = sys_get_temp_dir().'/hb-deploy-'.uniqid();
        File::ensureDirectoryExists($this->root.'/.git/refs/heads');
        File::put($this->root.'/.git/HEAD', "ref: refs/heads/main\n");
        File::put($this->root.'/composer.lock', '{"a":1}');
        $this->setCommit(str_repeat('a', 40));

        $this->app->instance(DeployState::class, new DeployState($this->root, $this->root.'/state.json'));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        // config:cache / route:cache inside tests would leak into later tests.
        File::delete([app()->getCachedConfigPath(), app()->getCachedRoutesPath()]);

        parent::tearDown();
    }

    protected function setCommit(string $sha): void
    {
        File::put($this->root.'/.git/refs/heads/main', $sha."\n");
    }

    protected function fakeSteps(): void
    {
        // Only intercept the cache/migrate steps; let deploy:post-pull itself run.
        foreach (['migrate', 'config:cache', 'route:cache', 'view:cache'] as $name) {
            Artisan::command($name.' {--force}', fn () => 0);
        }
    }

    public function test_reads_commit_from_loose_and_packed_refs(): void
    {
        $state = app(DeployState::class);
        $this->assertSame(str_repeat('a', 40), $state->currentCommit());

        File::delete($this->root.'/.git/refs/heads/main');
        File::put($this->root.'/.git/packed-refs', "# pack-refs\n".str_repeat('b', 40)." refs/heads/main\n");
        $this->assertSame(str_repeat('b', 40), $state->currentCommit());

        File::put($this->root.'/.git/HEAD', str_repeat('c', 40));
        $this->assertSame(str_repeat('c', 40), $state->currentCommit());
    }

    public function test_runs_steps_once_per_new_commit(): void
    {
        $this->fakeSteps();

        $this->artisan('deploy:post-pull')->expectsOutputToContain('migrate, config:cache, route:cache, view:cache')->assertSuccessful();
        $this->artisan('deploy:post-pull')->expectsOutputToContain('No new code')->assertSuccessful();

        $this->setCommit(str_repeat('d', 40));
        $this->artisan('deploy:post-pull')->expectsOutputToContain('Deploy steps done')->assertSuccessful();

        $last = app(DeployState::class)->lastApplied();
        $this->assertSame(str_repeat('d', 40), $last['commit']);
        $this->assertFalse($last['composer_lock_changed']);
    }

    public function test_skips_migrate_when_disabled_and_flags_composer_lock_change(): void
    {
        $this->fakeSteps();
        $this->artisan('deploy:post-pull')->assertSuccessful();

        config(['deploy.auto_migrate' => false]);
        File::put($this->root.'/composer.lock', '{"a":2}');
        $this->setCommit(str_repeat('e', 40));

        $this->artisan('deploy:post-pull')->assertSuccessful();

        $last = app(DeployState::class)->lastApplied();
        $this->assertNotContains('migrate', $last['steps']);
        $this->assertTrue($last['composer_lock_changed']);
    }

    public function test_failed_step_is_not_recorded_so_it_retries(): void
    {
        $this->fakeSteps();
        Artisan::command('route:cache', fn () => 1);

        $this->artisan('deploy:post-pull')->assertFailed();
        $this->assertNull(app(DeployState::class)->lastApplied());
    }

    public function test_is_scheduled_in_process_every_minute(): void
    {
        $event = collect($this->app->make(Schedule::class)->events())
            ->first(fn ($event) => ($event->description ?? null) === 'deploy:post-pull');

        $this->assertInstanceOf(CallbackEvent::class, $event);
        $this->assertSame('* * * * *', $event->expression);
    }

    public function test_version_endpoint_reports_commit(): void
    {
        $user = User::factory()->create();
        $plain = PersonalAccessToken::generateToken();
        $user->apiTokens()->create(['name' => 't', 'token' => PersonalAccessToken::hashToken($plain)]);

        $this->getJson('/api/v1/version')->assertStatus(401);

        $this->withHeaders(['Authorization' => 'Bearer '.$plain])
            ->getJson('/api/v1/version')
            ->assertOk()
            ->assertJsonPath('data.commit', str_repeat('a', 40))
            ->assertJsonPath('data.post_pull.up_to_date', false);
    }
}
